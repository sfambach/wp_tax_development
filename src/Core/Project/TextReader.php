<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Project;

use TaxmodDevelopment\Core\Structure;

/**
 * The project's «Abschnittstexte», keyed like the sections they fill (by building block). Several texts of one building
 * block follow each other in the project's order (ISA-WLAN test 30.12.2026: «Konzept» had four, only the last came out).
 */
final class TextReader
{
    public function __construct(private readonly Structure $structure)
    {
    }

    /**
     * @param list<int>                            $records the project's section texts
     * @param array<int, array<int, list<string>>> $values  record → relation → values
     * @return array<string, array{record: int, text: string, sum: string, images: list<int>}>
     */
    public function texts(array $records, array $values): array
    {
        $block  = $this->structure->id('dev_text_block');
        $text   = $this->structure->id('dev_text_text');
        $sum    = $this->structure->id('dev_text_checksum');
        $images = $this->structure->id('dev_text_images');
        $out    = [];

        foreach ($records as $record) {
            $row = $values[$record] ?? [];
            $id  = $block === null ? 0 : (int) ($row[$block][0] ?? 0);

            if ($id <= 0) {
                continue;
            }

            $own = [
                'record' => $record,
                'text'   => $text === null ? '' : (string) ($row[$text][0] ?? ''),
                'sum'    => $sum === null ? '' : (string) ($row[$sum][0] ?? ''),
                'images' => $images === null ? [] : Media::ids($row[$images] ?? []),
            ];
            $was = $out['b' . $id] ?? null;

            // The first text keeps the record; the checksum of joined texts is no single record's, so «changed» is not judged.
            $out['b' . $id] = $was === null ? $own : [
                'record' => $was['record'],
                'text'   => trim(trim($was['text']) . "\n\n" . trim($own['text'])),
                'sum'    => '',
                'images' => array_values(array_unique([...$was['images'], ...$own['images']])),
            ];
        }

        return $out;
    }
}
