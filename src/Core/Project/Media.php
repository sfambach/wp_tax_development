<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Project;

/**
 * A picture field keeps a library picture as «media:<id>» (the modeller's MediaType, Sonoff test 29.12.2026: «sent 5, stored 11»);
 * older values are the bare id.
 */
final class Media
{
    public static function id(string $raw): int
    {
        $raw = trim($raw);

        return str_starts_with($raw, 'media:') ? (int) substr($raw, 6) : (ctype_digit($raw) ? (int) $raw : 0);
    }

    /**
     * @param list<string|int> $raw
     * @return list<int>
     */
    public static function ids(array $raw): array
    {
        return array_values(array_filter(array_map(static fn ($v): int => self::id((string) $v), $raw)));
    }
}
