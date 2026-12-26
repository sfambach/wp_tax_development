<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Structure;

/**
 * B4 (decided 26.12.2026 by card): the test plan of a lot is its revision's steps plus the steps of its material's category,
 * inherited down the tree — «Soundkarten» adds the FM check to «Hardware» in general. Answers the stock's `taxmod_stock_test_steps`
 * in one batch for all lots (CD-7): nodes, paths, settings and steps, each read once.
 */
final class TopicTestSteps
{
    public function __construct(private readonly Structure $structure, private readonly ?ModelDoor $door = null)
    {
    }

    public static function boot(): void
    {
        add_filter('taxmod_stock_test_steps', static fn (mixed $steps, mixed $args): mixed => SettingTopicSource::available() && Plugin::structure()->isComplete()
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
        $field = $this->structure->id('dev_topic_test_steps');
        $root  = $this->structure->id('material');

        if ($field === null || $things === []) {
            return $steps;
        }

        $door   = $this->door ?? ModelDoor::shared();
        $nodeOf = $door->nodesOf(array_values(array_unique(array_map('intval', $things))));
        $paths  = $door->pathsOf(array_values(array_unique(array_filter(array_map('intval', $nodeOf)))));
        $levels = array_values(array_unique(array_merge([], ...array_values($paths))));
        $own    = $levels === [] ? [] : $door->settingValuesOf($levels, [$field], false);
        $ids    = [];

        foreach ($own as $values) {
            array_push($ids, ...array_map('intval', $values[$field] ?? []));
        }

        $rows = $ids === [] ? [] : $door->valuesOf(array_values(array_unique($ids)));

        foreach ($things as $lot => $thing) {
            $path = $paths[(int) ($nodeOf[(int) $thing] ?? 0)] ?? [];
            $at   = $root === null ? false : array_search($root, $path, true);
            $path = $at === false ? $path : array_slice($path, (int) $at);
            $have = array_flip(array_map(static fn (array $s): string => mb_strtolower(trim((string) ($s['instruction'] ?? ''))), $steps[(int) $lot] ?? []));

            foreach ($path as $node) {
                foreach (array_map('intval', $own[$node][$field] ?? []) as $step) {
                    $one = $this->step($rows[$step] ?? []);
                    $key = mb_strtolower($one['instruction']);

                    if ($one['instruction'] !== '' && ! isset($have[$key])) {
                        $steps[(int) $lot][] = $one;
                        $have[$key]          = true;
                    }
                }
            }
        }

        return $steps;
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
