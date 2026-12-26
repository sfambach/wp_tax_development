<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core;

/**
 * Where the development records live in the model: node, field and value ids by role name, read from one option.
 *
 * The module never names a node by its label; every id it reads or writes comes from here. `structure-live.json`
 * holds the ids of fambach.net once the model act B1 is applied.
 */
final class Structure
{
    /** The nodes the module stands on. */
    public const NODES = [
        'project',        // Projekt
        'revision',       // Revision
        'project_type',   // Projektarten (B1)
        'workflow_step',  // Ablaufschritte (B1)
        'building_block', // Bausteine (B1)
        'section',        // Abschnitt
        'section_text',   // Abschnittstexte (B1), composition of the project
        'material',       // Material, carries the topic settings
        'hardware',       // Hardware
        'test_step',      // Prüfschritt
    ];

    public const FIELDS = [
        'project_type_of', 'project_device', 'project_parts', 'project_motivation', 'project_texts', 'project_predecessor', 'project_preview',
        'type_name', 'type_title_prefix', 'type_intro', 'type_outline', 'type_steps', 'type_conclusion',
        'step_name', 'step_required', 'step_rule', 'step_position',
        'block_name', 'block_purpose', 'block_form', 'block_default', 'block_help', 'block_source',
        'section_heading', 'section_level', 'section_block', 'section_required', 'section_hidden', 'section_position',
        'text_block', 'text_text', 'text_images', 'text_checksum', 'text_position',
        'topic_sections', 'topic_test_steps', 'topic_required_values', 'topic_title_prefix',
        'revision_released', 'revision_released_at',
    ];

    /** @param array<string, int> $ids role name → id */
    private function __construct(private readonly array $ids)
    {
    }

    /** @param array<mixed> $raw */
    public static function fromArray(array $raw): self
    {
        $ids = [];

        foreach ($raw as $role => $id) {
            if (is_string($role) && (is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id > 0) {
                $ids[$role] = (int) $id;
            }
        }

        return new self($ids);
    }

    public function id(string $role): ?int
    {
        return $this->ids[$role] ?? null;
    }

    /** @return list<string> the roles the model does not name yet */
    public function missing(): array
    {
        return array_values(array_filter([...self::NODES, ...self::FIELDS], fn (string $role): bool => ! isset($this->ids[$role])));
    }

    public function isComplete(): bool
    {
        return $this->missing() === [];
    }
}
