<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Project\SectionReader;
use TaxmodDevelopment\Core\Project\TextReader;
use TaxmodDevelopment\Core\Project\TopicSource;
use TaxmodDevelopment\Core\Structure;
use TaxmodDevelopment\Core\Template\Conclusion;
use TaxmodDevelopment\Core\Template\Outline;
use TaxmodDevelopment\Core\Template\Renderer;

/**
 * A project as the template sees it: its outline (base + project type + topic) and its texts, read in a few queries,
 * and the post made from it (§6 of the concept). The only door into the model is {@see ModelDoor}.
 */
final class ProjectService
{
    public function __construct(
        private readonly Structure $structure,
        private readonly TopicSource $topics,
        private readonly ?ModelDoor $door = null,
    ) {
    }

    public function outline(int $project): Outline
    {
        $row     = $this->values([$project])[$project] ?? [];
        $type    = (int) ($row[$this->field('dev_project_type_of')][0] ?? 0);
        $device  = (int) ($row[$this->field('dev_project_device')][0] ?? 0);
        $topic   = $device > 0 ? ($this->door()->nodesOf([$device])[$device] ?? 0) : 0;
        $along   = $this->topics->sectionsAlong($topic > 0 ? $topic : $this->structure->id('material') ?? 0);
        $typeRow = $type > 0 ? ($this->values([$type])[$type] ?? []) : [];
        $typeSec = array_map('intval', $typeRow[$this->field('dev_type_outline')] ?? []);

        // Base (root of the topic path) first, then the project type, then the rest of the topic path down to the leaf.
        $base  = array_shift($along) ?? [];
        $lists = [$base, $typeSec, ...$along];
        $all   = $this->values(array_values(array_unique(array_merge(...$lists))));
        $read  = new SectionReader($this->structure);

        return Outline::compose(array_map(static fn (array $list): array => $read->sections($list, $all), $lists));
    }

    /** @return array<string, array{record: int, text: string, sum: string, images: list<int>}> */
    public function texts(int $project): array
    {
        $row     = $this->values([$project])[$project] ?? [];
        $records = array_map('intval', $row[$this->field('dev_project_texts')] ?? []);

        return (new TextReader($this->structure))->texts($records, $this->values($records));
    }

    /**
     * The post's block markup, built in memory — for the preview without a post and for «Beitrag erzeugen».
     *
     * @param array<string, string>                                $markup    section key → block markup the boundary owns
     * @param list<\TaxmodDevelopment\Core\Template\Revision> $revisions newest first, for the section `$revisionsKey`
     * @param array<string, array{price?: ?float, minutes?: ?float}> $facts section key → facts of «Fazit»
     */
    public function markup(int $project, array $markup = [], array $revisions = [], string $revisionsKey = '', array $facts = []): string
    {
        $texts = array_map(static fn (array $t): string => $t['text'], $this->texts($project));

        // The «Fazit» of a board: the manufacturing's price and soldering time in the cells the project left empty.
        foreach ($facts as $key => $fact) {
            $price        = isset($fact['price']) ? \Taxmod\WordPress\Admin\ListPage::money(round((float) $fact['price'], 2)) : null;
            $minutes      = isset($fact['minutes']) ? \Taxmod\WordPress\Admin\ListPage::number(round((float) $fact['minutes']), 0) . ' min' : null;
            $texts[$key]  = Conclusion::prefill((string) ($texts[$key] ?? ''), $price, $minutes);
        }

        return (new Renderer())->render($this->outline($project), $texts, $markup, $revisions, $revisionsKey);
    }

    /**
     * The required sections still empty — «Beitrag erzeugen» waits for them.
     *
     * @param string $openAfter see Outline::missing()
     * @return list<string> their headings
     */
    public function missing(int $project, string $openAfter = ''): array
    {
        $texts = array_map(static fn (array $t): string => $t['text'], $this->texts($project));

        return array_map(static fn ($s): string => $s->heading, $this->outline($project)->missing($texts, $openAfter));
    }

    /** @return array<int, array<int, list<string>>> */
    private function values(array $records): array
    {
        $records = array_values(array_filter(array_map('intval', $records)));

        return $records === [] ? [] : $this->door()->valuesOf($records);
    }

    private function field(string $role): int
    {
        return $this->structure->id($role) ?? 0;
    }

    private function door(): ModelDoor
    {
        return $this->door ?? ModelDoor::shared();
    }
}
