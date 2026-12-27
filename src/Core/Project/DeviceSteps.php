<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Project;

/**
 * Konzept §B4 «Schritte aus den Daten erzeugt»: one step «funktioniert» per connection, slot and memory slot of a device, and one
 * per onboard chip after its function (a YM3812 as «FM-Synthese» brings the FM check). Pure: the WordPress side reads the rows.
 */
final class DeviceSteps
{
    public const CONNECTION = 'connection';
    public const SLOT       = 'slot';
    public const MEMORY     = 'memory';
    public const ONBOARD    = 'onboard';

    /**
     * @param list<array{kind: string, name: string, count?: int, chip?: string}> $rows
     * @return list<string> instructions, each once, in the order of the rows
     */
    public static function of(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $name  = trim($row['name']);
            $chip  = trim($row['chip'] ?? '');
            $count = max(1, (int) ($row['count'] ?? 1));

            if ($name === '' && $chip === '') {
                continue;
            }

            $what = match ($row['kind']) {
                self::CONNECTION => sprintf('Anschluss %s', $name),
                self::SLOT       => sprintf('Steckplatz %s', $name),
                self::MEMORY     => sprintf('Speichersteckplatz %s', $name),
                self::ONBOARD    => $name === '' ? $chip : ($chip === '' ? $name : sprintf('%s (%s)', $name, $chip)),
                default          => $name,
            };
            $line = ($count > 1 ? $count . '× ' : '') . $what . ' funktioniert';

            if (! in_array($line, $out, true)) {
                $out[] = $line;
            }
        }

        return $out;
    }
}
