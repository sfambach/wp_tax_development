<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Project;

use TaxmodDevelopment\Core\Structure;
use TaxmodDevelopment\Core\Template\Section;

/**
 * Turns «Abschnitt» records (of a project type's outline or a topic's settings) into the template's sections.
 *
 * A section that names a building block is keyed by it, so the same block from base, type and topic is one section;
 * one without a block is keyed by its heading.
 */
final class SectionReader
{
    public function __construct(private readonly Structure $structure)
    {
    }

    /**
     * @param list<int>                              $order   the section records in their order in the list
     * @param array<int, array<int, list<string>>>   $values  record → relation → values
     * @return list<Section>
     */
    public function sections(array $order, array $values): array
    {
        $out = [];

        foreach (array_values($order) as $index => $record) {
            $row     = $values[$record] ?? [];
            $heading = trim($this->first($row, 'dev_section_heading'));

            if ($heading === '') {
                continue;
            }

            $block    = (int) $this->first($row, 'dev_section_block');
            $position = $this->first($row, 'dev_section_position');
            $level    = (int) $this->first($row, 'dev_section_level');
            $out[]    = new Section(
                key: self::key($block, $heading),
                heading: $heading,
                level: $level >= 2 ? $level : 2,
                form: $this->structure->formOf(($art = (int) $this->first($row, 'dev_section_form')) > 0 ? $art : null),
                required: $this->yes($row, 'dev_section_required'),
                hidden: $this->yes($row, 'dev_section_hidden'),
                position: is_numeric($position) ? (int) $position : ($index + 1) * 10,
                help: $this->first($row, 'dev_section_help'),
                preset: $this->first($row, 'dev_section_preset'),
            );
        }

        return $out;
    }

    public static function key(int $block, string $heading): string
    {
        if ($block > 0) {
            return 'b' . $block;
        }

        $slug = trim((string) preg_replace('/[^a-z0-9äöüß]+/u', '-', mb_strtolower($heading)), '-');

        return 'h-' . ($slug === '' ? md5($heading) : $slug);
    }

    /** @param array<int, list<string>> $row */
    private function first(array $row, string $role): string
    {
        $field = $this->structure->id($role);

        return $field === null ? '' : (string) ($row[$field][0] ?? '');
    }

    /** @param array<int, list<string>> $row */
    private function yes(array $row, string $role): bool
    {
        return in_array(strtolower($this->first($row, $role)), ['1', 'true', 'ja', 'yes'], true);
    }
}
