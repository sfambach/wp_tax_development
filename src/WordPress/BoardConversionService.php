<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Structure;

/**
 * «In Platine überführen» (bauplan §8 scenario 3): a «Zusammenstellung» becomes a board of its own. Its parts list («Benötigte
 * Teile», parts of the BOM position node) becomes the parts list of a first revision of a new build plan; texts, pictures and
 * sources stay. The project type turns to «Platine entwickeln». One act; way back: undo it ({@see self::undo()}).
 */
final class BoardConversionService
{
    public const TYPE_FROM = 'Zusammenstellung';
    public const TYPE_TO   = 'Platine entwickeln';

    public function __construct(private readonly Structure $structure, private readonly ?ModelDoor $door = null)
    {
    }

    /** Whether the project may be converted: it has parts and no build plan yet. */
    public function possible(int $project): bool
    {
        $row = $this->door()->valuesOf([$project])[$project] ?? [];

        return ($row[$this->field('dev_project_parts')] ?? []) !== [] && ($row[$this->field('project_boards')] ?? []) === [];
    }

    /** @return array{board: int, revision: int, act: int, positions: int} */
    public function convert(int $project): array
    {
        if (! $this->possible($project)) {
            throw new \DomainException(__('Only a project with parts and without a build plan can become a board.', 'taxmod-development'));
        }

        $door  = $this->door();
        $row   = $door->valuesOf([$project])[$project] ?? [];
        $parts = array_map('intval', $row[$this->field('dev_project_parts')] ?? []);
        $label = (int) $this->structure->id('label');
        $name  = (string) ($door->firstValuesOf([$project], [$label])[$project][$label] ?? '#' . $project);
        $node  = $door->targetOf($this->field('dev_project_parts'));
        $lines = [];

        foreach ($parts as $i => $part) {
            $lines['pos' . $i] = $this->copy($part, $node);
        }

        $project_values = [
            (string) $this->field('project_boards')    => ['values' => array_merge($row[$this->field('project_boards')] ?? [], ['@b'])],
            (string) $this->field('dev_project_parts') => ['values' => []],
        ];
        $type = $this->typeNamed(self::TYPE_TO);

        if ($type > 0) {
            $project_values[(string) $this->field('dev_project_type_of')] = (string) $type;
        }

        $answer = $door->write([
            ['op' => 'create_record', 'ref' => 'r', 'node' => (string) $this->node('board_revision'), 'values' => [(string) $label => '1.0', (string) $this->field('revision_positions') => $lines]],
            ['op' => 'create_record', 'ref' => 'b', 'node' => (string) $this->node('board'), 'values' => [(string) $label => $name, (string) $this->field('board_revisions') => ['values' => ['@r']]]],
            ['op' => 'set_values', 'record' => (string) $project, 'values' => $project_values],
        ]);

        $act = (int) ($answer['act'] ?? 0);

        return ['board' => (int) ($answer['refs']['b'] ?? 0), 'revision' => (int) ($answer['refs']['r'] ?? 0), 'act' => $act, 'positions' => count($lines)];
    }

    /**
     * The act of the project's conversion, read from the modeller's changelog (D-1611: a way back is never kept in an option): its
     * only plan, that plan's only revision and every position of it were created in one act. 0 when the project shows none.
     */
    public function actOf(int $project): int
    {
        $door   = $this->door();
        $boards = array_map('intval', ($door->valuesOf([$project])[$project] ?? [])[$this->field('project_boards')] ?? []);

        if (count($boards) !== 1) {
            return 0;
        }

        $revisions = array_map('intval', ($door->valuesOf($boards)[$boards[0]] ?? [])[$this->field('board_revisions')] ?? []);

        if (count($revisions) !== 1) {
            return 0;
        }

        $positions = array_map('intval', ($door->valuesOf($revisions)[$revisions[0]] ?? [])[$this->field('revision_positions')] ?? []);
        $records   = [$boards[0], $revisions[0], ...$positions];
        $acts      = ModelDoor::createdInAct($records);

        if ($positions === [] || count($acts) !== count($records)) {
            return 0;
        }

        $act = array_unique(array_values($acts));

        return count($act) === 1 ? (int) $act[0] : 0;
    }

    /** Way back: undo the conversion's act; the parts list returns to the project, plan and revision go. */
    public function undo(int $project): void
    {
        $act = $this->actOf($project);

        if ($act <= 0) {
            throw new \DomainException(__('There is no conversion of this project to take back.', 'taxmod-development'));
        }

        try {
            $this->door()->write([['op' => 'undo_act', 'act' => $act]]);
        } catch (\Throwable $refused) {
            // The modeller refuses once plan or revision were worked on since: then the way back is by hand.
            throw new \DomainException(__('The build plan or its revision was changed since the conversion, so it cannot be taken back as a whole. Change the plan and the project by hand.', 'taxmod-development'), 0, $refused);
        }
    }

    /**
     * A part's values as a new part of another field of the same node: plain values as they are, own parts copied in turn,
     * fields the model computes (D-888) left to the model.
     *
     * @return array<string, mixed>
     */
    private function copy(int $part, int $node): array
    {
        $door   = $this->door();
        $fields = $node > 0 ? $door->fields($node) : [];
        $out    = [];

        foreach ($door->valuesOf([$part])[$part] ?? [] as $field => $values) {
            $meta = $fields[$field] ?? null;

            if ($meta === null || $meta['composed'] || $values === []) {
                continue;
            }

            // A composition of a simple type holds values; only one of a node holds parts of its own.
            if ($meta['kind'] === 'composition' && $meta['type'] === null) {
                $inner = [];

                // A field taking one part gets it made with its record (a unit value): key "0" fills that one, any other adds one.
                $one = ! str_ends_with((string) $meta['multiplicity'], '*');

                foreach (array_map('intval', $values) as $i => $child) {
                    $inner[$one && $i === 0 ? '0' : 'p' . $i] = $this->copy($child, (int) $meta['target']);
                }

                $out[(string) $field] = $inner;
            } else {
                // A field taking several wants a list, also of one; a field taking one its text.
                $out[(string) $field] = str_ends_with((string) $meta['multiplicity'], '*') ? ['values' => array_map('strval', $values)] : (string) $values[0];
            }
        }

        return $out;
    }

    private function typeNamed(string $name): int
    {
        $node  = $this->node('dev_project_type');
        $field = (int) $this->structure->id('dev_type_name');
        $door  = $this->door();
        $ids   = array_map('intval', $node > 0 ? array_keys($door->records($node)) : []);

        foreach ($ids === [] ? [] : $door->firstValuesOf($ids, [$field]) as $id => $row) {
            if (trim((string) ($row[$field] ?? '')) === $name) {
                return (int) $id;
            }
        }

        return 0;
    }

    private function field(string $role): int
    {
        return (int) ($this->structure->id($role) ?? throw new \DomainException('Role ' . $role . ' is missing.'));
    }

    private function node(string $role): int
    {
        return $this->field($role);
    }

    private function door(): ModelDoor
    {
        return $this->door ?? ModelDoor::shared();
    }
}
