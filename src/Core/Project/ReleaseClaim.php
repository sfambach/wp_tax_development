<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Project;

/**
 * Stefan 01.01.2027 («freigegeben am und freigeben weiter nach oben … einfach mit einem Button freigeben, nur im Anzeigefeld»):
 * «Freigegeben» and «Freigegeben am» of a revision are this module's (D-1334) — the record editor shows them read-only at its top,
 * «Freigeben» beside the tick, «Freigabe zurücknehmen» once it is set (D-1611), the date without a button.
 */
final class ReleaseClaim
{
    /**
     * @param string $act the address of the one button — release or its way back; '' for someone without the right
     * @return array<int, array{label: string, url: string}> relation id → the claim the modeller's filter takes
     */
    public static function claims(int $flag, int $when, bool $released, string $act, string $release, string $withdraw, string $shown): array
    {
        $out = [];

        if ($flag > 0) {
            // 'head': the revision's head shows it (Stefan 2027-01-01 «in den gesamten Kopf integrieren»), the form leaves it out.
            $out[$flag] = ['label' => $released ? $withdraw : $release, 'url' => $act, 'head' => true];
        }

        if ($when > 0) {
            // A label without an address: read-only, no button (the modeller's rule for claims).
            $out[$when] = ['label' => $shown, 'url' => '', 'head' => true];
        }

        return $out;
    }

    /** «01.01.2027 20:45» from «2027-01-01 20:45», «01.01.2027» from a date alone; '' when nothing is stored. */
    public static function shownDate(string $stored): string
    {
        $stored = trim($stored);

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/', $stored, $m)) {
            return $stored;
        }

        return $m[3] . '.' . $m[2] . '.' . $m[1] . (($m[4] ?? '') === '' ? '' : ' ' . $m[4]);
    }

    /** The stored tick as a yes: «1» or «true». */
    public static function isReleased(mixed $stored): bool
    {
        return in_array((string) (is_scalar($stored) ? $stored : ''), ['1', 'true'], true);
    }
}
