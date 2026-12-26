<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Project;

/**
 * Which revisions may be ordered or built (Stefan 26.12.2026: release before manufacturing or ordering).
 *
 * Until the one-time release of the existing revisions is done, the gate is off and answers null — «every revision», as
 * before the module. An empty list means «none».
 */
final class ReleaseGate
{
    /**
     * @param list<int>        $revisions asked
     * @param array<int, bool> $released  revision → its tick «Freigegeben»
     * @return list<int>|null
     */
    public static function released(array $revisions, array $released, bool $active): ?array
    {
        if (! $active) {
            return null;
        }

        return array_values(array_filter(array_map('intval', $revisions), static fn (int $r): bool => ($released[$r] ?? false) === true));
    }
}
