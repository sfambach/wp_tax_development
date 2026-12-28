<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\Core\Exception\ModelDoorRefused;
use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Project\DeviceSteps;
use TaxmodDevelopment\Core\Structure;

/**
 * B4 (decided 26.12.2026 by card): the test plan of a lot is its revision's steps plus the steps of the topics along its material's
 * group path — «Soundkarten» adds the FM check to «Hardware» in general. Answers the stock's `taxmod_stock_test_steps` in one batch
 * for all lots (CD-7): nodes, paths, topic records and steps, each read once.
 */
final class TopicTestSteps
{
    public function __construct(private readonly Structure $structure, private readonly ?ModelDoor $door = null)
    {
    }

    public static function boot(): void
    {
        add_filter('taxmod_stock_test_steps', static fn (mixed $steps, mixed $args): mixed => Plugin::structure()->isComplete()
            ? (new self(Plugin::structure()))->add(is_array($steps) ? $steps : [], (array) (is_array($args) ? ($args['things'] ?? []) : []))
            : $steps, 10, 2);
    }

    /**
     * @param array<int, list<array<string, mixed>>> $steps  lot → the revision's steps
     * @param array<int, int>                      $things lot → material
     * @return array<int, list<array<string, mixed>>>
     */
    public function add(array $steps, array $things): array
    {
        if ($this->structure->id('dev_topic') === null || $things === []) {
            return $steps;
        }

        // A copy without the topic nodes the roles name (Earth test 28.12.) keeps the revision's own steps; the page stays up.
        try {
            return $this->withTopics($steps, $things);
        } catch (ModelDoorRefused) {
            return $steps;
        }
    }

    /**
     * @param array<int, list<array<string, mixed>>> $steps
     * @param array<int, int>                      $things
     * @return array<int, list<array<string, mixed>>>
     */
    private function withTopics(array $steps, array $things): array
    {

        $door   = $this->door ?? ModelDoor::shared();
        $nodeOf = $door->nodesOf(array_values(array_unique(array_map('intval', $things))));
        $along  = (new ThemeTopicSource($this->structure, $door))->alongMany(array_values(array_filter(array_map('intval', $nodeOf))));
        $ids    = [];

        foreach ($along as $levels) {
            foreach ($levels as $topic) {
                array_push($ids, ...$topic['steps']);
            }
        }

        $rows = $ids === [] ? [] : $door->valuesOf(array_values(array_unique($ids)));

        $device = $this->deviceSteps(array_values(array_unique(array_map('intval', $things))), $nodeOf, $door);

        foreach ($things as $lot => $thing) {
            $have = array_flip(array_map(static fn (array $s): string => mb_strtolower(trim((string) ($s['instruction'] ?? ''))), $steps[(int) $lot] ?? []));

            foreach ($along[(int) ($nodeOf[(int) $thing] ?? 0)] ?? [] as $topic) {
                foreach ($topic['steps'] as $step) {
                    $one = $this->step($rows[$step] ?? []);
                    $key = mb_strtolower($one['instruction']);

                    if ($one['instruction'] !== '' && ! isset($have[$key])) {
                        $steps[(int) $lot][] = $one;
                        $have[$key]          = true;
                    }
                }
            }

            foreach ($device[(int) $thing] ?? [] as $instruction) {
                if (! isset($have[mb_strtolower($instruction)])) {
                    $steps[(int) $lot][]               = ['instruction' => $instruction, 'firmware' => '', 'kind' => 'check'];
                    $have[mb_strtolower($instruction)] = true;
                }
            }
        }

        return $steps;
    }

    /**
     * The steps each device brings from its own data (Konzept §B4): its connections, slots, memory slots and onboard chips, found
     * by the node each field points to. Batched: the devices, their parts, the names of what the parts choose, once each (CD-7).
     *
     * @param list<int>      $things
     * @param array<int, int> $nodeOf
     * @return array<int, list<string>> material → instructions
     */
    private function deviceSteps(array $things, array $nodeOf, ModelDoor $door): array
    {
        $s     = $this->structure;
        $kinds = array_filter([
            DeviceSteps::CONNECTION => [$s->id('device_connection'), $s->id('connection_interface'), $s->id('connection_count')],
            DeviceSteps::SLOT       => [$s->id('device_slot'), $s->id('slot_bus'), $s->id('slot_count')],
            DeviceSteps::MEMORY     => [$s->id('device_memory_slot'), $s->id('memory_kind'), $s->id('memory_count')],
            DeviceSteps::ONBOARD    => [$s->id('device_onboard'), $s->id('onboard_function'), $s->id('onboard_chip')],
        ], static fn (array $ids): bool => ! in_array(null, $ids, true));

        if ($kinds === [] || $things === []) {
            return [];
        }

        $byTarget = [];

        foreach ($kinds as $kind => $ids) {
            $byTarget[(int) $ids[0]] = $kind;
        }

        $rows   = $door->valuesOf($things);
        $held   = [];
        $fields = [];

        foreach ($things as $thing) {
            $node = (int) ($nodeOf[$thing] ?? 0);

            foreach ($node > 0 ? ($fields[$node] ??= $door->fields($node)) : [] as $field => $meta) {
                $kind = $byTarget[(int) $meta['target']] ?? null;

                if ($kind !== null) {
                    foreach ($rows[$thing][$field] ?? [] as $part) {
                        $held[$thing][] = [$kind, (int) $part];
                    }
                }
            }
        }

        $partIds = array_merge([], ...array_map(static fn (array $l): array => array_column($l, 1), array_values($held)));
        $parts   = $partIds === [] ? [] : $door->valuesOf($partIds);
        $chosen  = [];

        foreach ($held as $list) {
            foreach ($list as [$kind, $part]) {
                $chosen[] = (int) ($parts[$part][(int) $kinds[$kind][1]][0] ?? 0);
            }
        }

        $names = $this->namesOf(array_values(array_unique(array_filter($chosen))), $door);
        $out   = [];

        foreach ($held as $thing => $list) {
            $lines = [];

            foreach ($list as [$kind, $part]) {
                $row    = $parts[$part] ?? [];
                $choice = (int) ($row[(int) $kinds[$kind][1]][0] ?? 0);
                $third  = trim((string) ($row[(int) $kinds[$kind][2]][0] ?? ''));
                $lines[] = $kind === DeviceSteps::ONBOARD
                    ? ['kind' => $kind, 'name' => $names[$choice] ?? '', 'chip' => $third]
                    : ['kind' => $kind, 'name' => $names[$choice] ?? '', 'count' => (int) $third];
            }

            $out[$thing] = DeviceSteps::of($lines);
        }

        return $out;
    }

    /**
     * Names of what a part chooses: a record (Schnittstelle, Bus) by its label, a node (Onboard-Funktion, Modulart) by its name.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    private function namesOf(array $ids, ModelDoor $door): array
    {
        if ($ids === []) {
            return [];
        }

        $label = (int) $this->structure->id('label');
        $out   = [];

        foreach ($door->firstValuesOf($ids, [$label]) as $id => $row) {
            if (trim((string) ($row[$label] ?? '')) !== '') {
                $out[(int) $id] = trim((string) $row[$label]);
            }
        }

        $nodes = array_values(array_diff($ids, array_keys($out)));

        foreach ($nodes === [] ? [] : $door->pathsOf($nodes) as $node => $path) {
            $parent = count($path) > 1 ? (int) $path[count($path) - 2] : 0;
            $name   = $parent > 0 ? ($door->children($parent)[(int) $node] ?? '') : '';

            if ($name !== '') {
                $out[(int) $node] = $name;
            }
        }

        return $out;
    }

    /**
     * A step record as the stock reads one; kind, target, tolerance and unit only where the model has them (the stock's roles).
     *
     * @param array<int, list<string>> $row
     * @return array{instruction: string, firmware: string, kind?: string, target?: string, tolerance?: string, unit?: int}
     */
    private function step(array $row): array
    {
        $map = ModelDoor::roles();
        $get = static fn (?int $f): string => $f === null ? '' : trim((string) ($row[$f][0] ?? ''));
        $out = ['instruction' => $get($this->structure->id('dev_check_instruction')), 'firmware' => $get($this->structure->id('dev_check_firmware'))];

        foreach (['target' => 'test_target', 'tolerance' => 'test_tolerance'] as $key => $role) {
            $value = $get($map->find('fields', $role));

            if ($value !== '') {
                $out[$key] = $value;
            }
        }

        // The stock's kinds: a target makes a measuring point, a firmware a flashing step, otherwise a check.
        $out['kind'] = isset($out['target']) ? 'point' : ($out['firmware'] !== '' ? 'firmware' : 'check');

        $unit = $get($map->find('fields', 'test_unit'));

        if ($unit !== '') {
            $out['unit'] = (int) $unit;
        }

        return $out;
    }
}
