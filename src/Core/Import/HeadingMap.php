<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Import;

/**
 * Which building block an old heading means: by its name, else by a synonym («Aufbau» → «Zusammenbau», «Log» → «Logbuch»).
 * What fits nothing goes to «Sonstiges (übernommen)», so nothing is lost.
 */
final class HeadingMap
{
    public const LEFTOVER = 'Sonstiges (übernommen)';

    /** @var array<string, string> normalised synonym → block name */
    private const SYNONYMS = [
        'aufbau' => 'Zusammenbau', 'bau' => 'Zusammenbau', 'montage' => 'Zusammenbau',
        'log' => 'Logbuch', 'changelog' => 'Logbuch', 'änderungen' => 'Logbuch',
        'links' => 'Quellen', 'quellen und links' => 'Quellen', 'zum projekt' => 'Quellen', 'downloads' => 'Quellen',
        'bilder' => 'Ansichten', 'galerie' => 'Ansichten', 'fotos' => 'Ansichten',
        'fazit und ausblick' => 'Fazit', 'zusammenfassung' => 'Fazit', 'ergebnis' => 'Fazit',
        'technische daten' => 'Fakten', 'daten' => 'Fakten', 'eigenschaften' => 'Fakten',
        'fehler' => 'Probleme', 'bekannte probleme' => 'Probleme', 'troubleshooting' => 'Probleme',
        'stückliste' => 'Bauteile', 'bom' => 'Bauteile', 'teileliste' => 'Benötigte Teile',
        'einleitung und motivation' => 'Einleitung', 'motivation' => 'Einleitung', 'beschreibung' => 'Einleitung',
    ];

    /** @param list<string> $blocks the names of the building blocks */
    public function __construct(private readonly array $blocks)
    {
    }

    public function blockFor(string $heading): string
    {
        $key = self::normal($heading);

        foreach ($this->blocks as $block) {
            if (self::normal($block) === $key) {
                return $block;
            }
        }

        $synonym = self::SYNONYMS[$key] ?? null;

        return $synonym !== null && in_array($synonym, $this->blocks, true) ? $synonym : self::LEFTOVER;
    }

    private static function normal(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(trim($text, " \t\n:–-"))));
    }
}
