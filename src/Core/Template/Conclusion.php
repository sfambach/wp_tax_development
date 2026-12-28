<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Template;

/**
 * Konzept «Fazit = Tabelle mit festen Zeilen»: for a board the manufacturing fills in the price per piece and the soldering time
 * of the last completion. Only empty cells are filled: a value the project holds always wins.
 */
final class Conclusion
{
    public const PRICE   = 'Preis je Stück';
    public const MINUTES = 'Lötdauer je Stück';
    private const HEAD   = 'Punkt | Ergebnis';

    /**
     * The table text of «Fazit» with the facts in their rows; the text itself when there is nothing to add. The facts come shown
     * already (the modeller's formatters: money, number), so this class only places them.
     */
    public static function prefill(string $text, ?string $price, ?string $minutes): string
    {
        $facts = array_filter([self::PRICE => $price, self::MINUTES => $minutes], static fn (?string $v): bool => $v !== null && trim($v) !== '');

        if ($facts === []) {
            return $text;
        }

        $rows = array_values(array_filter(array_map('trim', preg_split('/\R/u', trim($text)) ?: []), static fn (string $r): bool => $r !== ''));

        if ($rows === []) {
            $rows = [self::HEAD];
        }

        foreach ($rows as $i => $row) {
            if ($i === 0) {
                continue;
            }

            $cells = array_map('trim', explode('|', $row));
            $name  = $cells[0];

            if (isset($facts[$name])) {
                if (trim($cells[1] ?? '') === '') {
                    $cells[1]   = $facts[$name];
                    $rows[$i]   = implode(' | ', $cells);
                }

                unset($facts[$name]);
            }
        }

        foreach ($facts as $name => $value) {
            $rows[] = $name . ' | ' . $value;
        }

        return implode("\n", $rows);
    }
}
