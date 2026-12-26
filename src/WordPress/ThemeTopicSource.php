<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Project\TopicSource;
use TaxmodDevelopment\Core\Structure;

/**
 * The topic part from the records of «Themen» (D-1838, Prüftor Modeller 26.12.2026): one record per topic, «Gilt für» names the
 * material group it holds for. Along a node's path, root first, each level adds the sections and test steps of its own topic
 * record; the root (Material) holds the base every post has. Every topic record is read once per request, in one batch (CD-7).
 */
final class ThemeTopicSource implements TopicSource
{
    /** @var array<int, array{sections: list<int>, steps: list<int>, prefix: string}>|null node → its topic */
    private static ?array $byNode = null;

    public function __construct(private readonly Structure $structure, private readonly ?ModelDoor $door = null)
    {
    }

    /** Whether the model holds topics at all; without the node the outline is base + project type only. */
    public static function available(): bool
    {
        return Plugin::structure()->id('dev_topic') !== null;
    }

    public static function forget(): void
    {
        self::$byNode = null;
    }

    public function sectionsAlong(int $node): array
    {
        return array_map(static fn (array $topic): array => $topic['sections'], $this->along($node));
    }

    /** @return list<list<int>> per level of the path, root first: the test step records of its own topic */
    public function stepsAlong(int $node): array
    {
        return array_map(static fn (array $topic): array => $topic['steps'], $this->along($node));
    }

    /**
     * The topics of many nodes' paths, root first, for the stock's batch of lots.
     *
     * @param list<int> $nodes
     * @return array<int, list<array{sections: list<int>, steps: list<int>, prefix: string}>>
     */
    public function alongMany(array $nodes): array
    {
        $nodes = array_values(array_unique(array_filter(array_map('intval', $nodes))));

        if ($nodes === [] || $this->structure->id('dev_topic') === null) {
            return array_fill_keys($nodes, []);
        }

        $door   = $this->door ?? ModelDoor::shared();
        $paths  = $door->pathsOf($nodes);
        $topics = $this->topics();
        $root   = $this->structure->id('material');
        $out    = [];

        foreach ($nodes as $node) {
            $path  = $paths[$node] ?? [$node];
            $start = $root === null ? false : array_search($root, $path, true);
            $path  = $start === false ? $path : array_slice($path, (int) $start);
            $out[$node] = array_map(static fn (int $level): array => $topics[$level] ?? ['sections' => [], 'steps' => [], 'prefix' => ''], $path);
        }

        return $out;
    }

    /** @return list<array{sections: list<int>, steps: list<int>, prefix: string}> */
    private function along(int $node): array
    {
        return $node <= 0 ? [] : ($this->alongMany([$node])[$node] ?? []);
    }

    /** @return array<int, array{sections: list<int>, steps: list<int>, prefix: string}> */
    private function topics(): array
    {
        if (self::$byNode !== null) {
            return self::$byNode;
        }

        $door    = $this->door ?? ModelDoor::shared();
        $node    = (int) $this->structure->id('dev_topic');
        $applies = (int) $this->structure->id('dev_topic_applies');
        $secs    = (int) $this->structure->id('dev_topic_sections');
        $steps   = (int) $this->structure->id('dev_topic_test_steps');
        $prefix  = (int) $this->structure->id('dev_topic_title_prefix');
        $records = array_map('intval', array_keys($door->records($node)));
        $rows    = $records === [] ? [] : $door->valuesOf($records);
        $out     = [];

        foreach ($rows as $row) {
            $for = (int) ($row[$applies][0] ?? 0);

            if ($for <= 0) {
                continue;
            }

            // Two records for one group add up rather than one hiding the other.
            $out[$for] = [
                'sections' => [...($out[$for]['sections'] ?? []), ...array_map('intval', $row[$secs] ?? [])],
                'steps'    => [...($out[$for]['steps'] ?? []), ...array_map('intval', $row[$steps] ?? [])],
                'prefix'   => ($out[$for]['prefix'] ?? '') !== '' ? $out[$for]['prefix'] : trim((string) ($row[$prefix][0] ?? '')),
            ];
        }

        return self::$byNode = $out;
    }
}
