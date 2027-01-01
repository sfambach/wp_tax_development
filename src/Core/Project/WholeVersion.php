<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Project;

/**
 * Stefan 01.01.2027: a released revision carries a whole number — «0.4» becomes «1.0», «1.3» becomes «2.0», «Rev 0.1» becomes
 * «Rev 1.0». The number is only proposed: a whole one («1.0», «Rev 5», «v2»), an empty one or one another revision of the plan
 * already carries is left as it is, and nothing is made up.
 */
final class WholeVersion
{
    /**
     * @param list<string> $taken the versions of the plan's other revisions
     * @return string the whole number to propose, '' when there is none
     */
    public static function next(string $version, array $taken = []): string
    {
        $parts = self::parts($version);

        if ($parts === null || array_sum($parts[2]) === 0) {
            return '';
        }

        $next = $parts[0] . ($parts[1] + 1) . str_repeat('.0', count($parts[2]));

        return self::isTaken($next, $taken) ? '' : $next;
    }

    /** @param list<string> $taken */
    public static function isTaken(string $version, array $taken): bool
    {
        $key = self::key($version);

        foreach ($taken as $other) {
            if ($key !== '' && self::key($other) === $key) {
                return true;
            }
        }

        return false;
    }

    /** The revision's word with the new number where it ended with the old one («Hauptplatine 0.4» → «Hauptplatine 1.0»). */
    public static function relabel(string $label, string $old, string $new): string
    {
        $old = trim($old);

        if ($old === '' || trim($new) === '') {
            return $label;
        }

        return (string) preg_replace('/(?<![\p{L}\p{N}.])' . preg_quote($old, '/') . '(\s*)$/iu', addcslashes(trim($new), '\\$') . '$1', $label, 1);
    }

    /** @return array{0: string, 1: int, 2: list<int>}|null prefix («Rev », «v»), main number, the numbers after it */
    private static function parts(string $version): ?array
    {
        if (preg_match('/^(\D*?)(\d+)((?:\.\d+)*)$/u', trim($version), $m) !== 1) {
            return null;
        }

        $rest = $m[3] === '' ? [] : array_map('intval', explode('.', substr($m[3], 1)));

        return [$m[1], (int) $m[2], $rest];
    }

    /** «Rev 1.0», «v1.0» and «1» are the same number. */
    private static function key(string $version): string
    {
        $parts = self::parts($version);

        if ($parts === null) {
            return mb_strtolower(trim($version));
        }

        $rest = $parts[2];

        while ($rest !== [] && end($rest) === 0) {
            array_pop($rest);
        }

        return implode('.', [$parts[1], ...$rest]);
    }
}
