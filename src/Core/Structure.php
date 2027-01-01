<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core;

/**
 * Where the development records live in the model: node and field ids by role name (D-1394).
 *
 * The module never names a node by its label or id; every id it reads or writes comes from the modeller's role table.
 * `roles-live.json` offers the ids of fambach.net to that table once per release.
 */
final class Structure
{
    /**
     * The nodes the module stands on, as role names of the modeller's one role table (D-1394). The first four are shared with
     * the other modules; the module's own carry the prefix `dev_`.
     */
    public const NODES = [
        'project', 'board', 'board_revision', 'material', 'hardware',
        'dev_project_type', 'dev_workflow_step', 'dev_topic', 'dev_building_block', 'dev_section', 'dev_section_text', 'dev_test_step', 'dev_medium',
    ];

    public const FIELDS = [
        'label', 'description', 'images', 'project_boards', 'board_revisions', 'revision_positions', 'dev_medium_address', 'dev_medium_caption',
        'dev_project_type_of', 'dev_project_device', 'dev_project_parts', 'dev_project_motivation', 'dev_project_texts', 'dev_project_predecessor', 'dev_project_preview', 'dev_project_posts',
        'dev_type_name', 'dev_type_title_prefix', 'dev_type_intro', 'dev_type_outline', 'dev_type_steps', 'dev_type_conclusion',
        'dev_step_name', 'dev_step_required', 'dev_step_rule', 'dev_step_position',
        'dev_block_name', 'dev_block_purpose', 'dev_block_form', 'dev_block_default', 'dev_block_help', 'dev_block_source',
        'dev_section_heading', 'dev_section_level', 'dev_section_form', 'dev_section_help', 'dev_section_preset', 'dev_section_block', 'dev_section_required', 'dev_section_hidden', 'dev_section_position',
        'dev_text_block', 'dev_text_text', 'dev_text_images', 'dev_text_checksum', 'dev_text_position',
        'dev_check_instruction', 'dev_check_firmware',
        'dev_topic_applies', 'dev_topic_sections', 'dev_topic_test_steps', 'dev_topic_required_values', 'dev_topic_title_prefix',
        'dev_revision_released', 'dev_revision_released_at',
    ];

    /**
     * Optional roles: without them only what they serve is left out. Konzept §B4: where a device keeps its connections, slots,
     * memory slots and onboard chips (Mainboards, Erweiterungskarten); B7: the shared list of sources («Quellenverzeichnis»); `dev_project_links` the project's «Links» (media records), which the post lists
     * under «Weitere Quellen» when no text names them; `assembled_revision`/`bare_board_revision` the materials built from / sold as a
     * revision (roles shared with Fertigung), whose pictures make a board project's gallery.
     */
    public const OPTIONAL_NODES  = ['device_connection', 'device_slot', 'device_memory_slot', 'device_onboard', 'source_entry'];
    public const OPTIONAL_FIELDS = ['connection_interface', 'connection_count', 'slot_bus', 'slot_count', 'memory_kind', 'memory_count', 'onboard_function', 'onboard_chip',
        'source_website', 'source_note', 'project_sources', 'dev_project_links', 'assembled_revision', 'bare_board_revision', 'revision_version'];

    /** The choices of «Art» of a section (and «Form» of a building block) → the renderer's form. */
    public const FORMS = [
        'dev_form_text'    => 'text',
        'dev_form_gallery' => 'gallery',
        'dev_form_list'    => 'list',
        'dev_form_table'   => 'table',
        'dev_form_snippet' => 'text',
        'dev_form_data'    => 'data',
        'dev_form_sources' => 'sources',
        'dev_form_log'     => 'log',
        'dev_form_related' => 'related',
    ];

    /** The choices of «Datenquelle» of a building block: where a data section's block takes its record from. */
    public const SOURCES = [
        'dev_source_hand'          => 'hand',
        'dev_source_project'       => 'project',
        'dev_source_revision'      => 'revision',
        'dev_source_device'        => 'device',
        'dev_source_manufacturing' => 'manufacturing',
    ];

    /** @return array<string, list<string>> group → role names, as `taxmod_roles` wants them */
    public static function declared(): array
    {
        return ['nodes' => [...self::NODES, ...self::OPTIONAL_NODES], 'fields' => [...self::FIELDS, ...self::OPTIONAL_FIELDS], 'values' => [...array_keys(self::FORMS), ...array_keys(self::SOURCES)]];
    }

    /** Where a chosen «Datenquelle» takes the data from; none chosen is the project. */
    public function sourceOf(?int $value): string
    {
        foreach (self::SOURCES as $role => $source) {
            if ($value !== null && $this->id($role) === $value) {
                return $source;
            }
        }

        return 'project';
    }

    /** The renderer's form of a chosen «Art»; a choice the module does not know is free text. */
    public function formOf(?int $value): string
    {
        foreach (self::FORMS as $role => $form) {
            if ($value !== null && $this->id($role) === $value) {
                return $form;
            }
        }

        return 'text';
    }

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
        return array_values(array_filter([...self::NODES, ...self::FIELDS, ...array_keys(self::FORMS), ...array_keys(self::SOURCES)], fn (string $role): bool => ! isset($this->ids[$role])));
    }

    public function isComplete(): bool
    {
        return $this->missing() === [];
    }
}
