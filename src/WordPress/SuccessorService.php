<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Structure;

/**
 * «Nachfolgeprojekt anlegen» (decided 26.12.2026: a new build plan is a successor project with its own post, like ISA RAM 2.0 ↔ 1.1).
 * The copy takes over texts, pictures, sources and links as its starting point and names its predecessor; build plans, posts
 * and the preview stay with the old project. One act; way back: undo it. The name is the model's to compute (D-1175), so it is changed in the editor that opens.
 */
final class SuccessorService
{
    public function __construct(private readonly Structure $structure, private readonly ?ModelDoor $door = null)
    {
    }

    /** @return array{project: int, act: int} */
    public function create(int $project): array
    {
        $door  = $this->door ?? ModelDoor::shared();
        $clear = [];

        foreach (['project_boards', 'dev_project_posts', 'dev_project_preview'] as $role) {
            $field = $this->structure->id($role);

            if ($field !== null) {
                $clear[(string) $field] = ['values' => []];
            }
        }

        $values = $clear + [(string) $this->structure->id('dev_project_predecessor') => (string) $project];

        $answer = $door->write([
            ['op' => 'duplicate_record', 'ref' => 'next', 'record' => (string) $project],
            ['op' => 'set_values', 'record' => '@next', 'values' => $values],
        ]);

        return ['project' => (int) ($answer['refs']['next'] ?? 0), 'act' => (int) ($answer['act'] ?? 0)];
    }
}
