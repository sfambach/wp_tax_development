<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Project\WholeVersion;
use TaxmodDevelopment\Core\Structure;

/**
 * «Freigegeben» at a revision (Stefan 26.12.2026: release before building or ordering), and the one-time transition: every
 * revision something already points at — an order, a bought board, a purchase — is released once by Stefan's card, and only
 * then the switch makes the filter count (bauplan B2).
 */
final class ReleaseService
{
    public function __construct(private readonly Structure $structure, private readonly ?ModelDoor $door = null)
    {
    }

    /**
     * @param list<int> $revisions empty with `$transition`: every revision in use
     * @param array<int, string> $versions revision → its new «Version» (Stefan 01.01.2027: released, a revision carries a whole
     *        number); the revision's word follows where it ended with the old number
     * @return array{revisions: list<array{revision: int, label: string, released: bool}>, act: int, switch: bool}
     */
    public function release(array $revisions, bool $transition, bool $dryRun = true, array $versions = []): array
    {
        $door     = $this->door ?? ModelDoor::shared();
        $flag     = (int) $this->structure->id('dev_revision_released');
        $when     = (int) $this->structure->id('dev_revision_released_at');
        $label    = (int) $this->structure->id('label');
        $revisions = $transition ? $this->inUse() : array_values(array_filter(array_map('intval', $revisions)));
        $values   = $revisions === [] ? [] : $door->valuesOf($revisions);
        $names    = $revisions === [] ? [] : $door->firstValuesOf($revisions, [$label]);
        // Stefan 01.01.2027: a revision is named once, with its number — as Fertigung names it (taxmod_mf_revision_names).
        $named    = $revisions === [] || ! function_exists('apply_filters') ? null : apply_filters('taxmod_mf_revision_names', null, $revisions);
        $out      = [];
        $changes  = [];

        foreach ($revisions as $revision) {
            $done  = in_array((string) ($values[$revision][$flag][0] ?? ''), ['1', 'true'], true);
            $out[] = ['revision' => $revision, 'label' => (string) (is_array($named) && isset($named[$revision]) ? $named[$revision] : ($names[$revision][$label] ?? '#' . $revision)), 'released' => $done];

            if (! $done) {
                $changes[] = ['op' => 'set_values', 'record' => (string) $revision, 'values' => [(string) $flag => '1', (string) $when => current_time('Y-m-d H:i')]
                    + $this->renumbered($revision, trim((string) ($versions[$revision] ?? '')), $values[$revision] ?? [], (string) ($names[$revision][$label] ?? ''))];
            }
        }

        $act = 0;

        if (! $dryRun && $changes !== []) {
            $act = (int) (($door->write($changes))['act'] ?? 0);
        }

        if (! $dryRun && $transition) {
            update_option(Hooks::RELEASE_ACTIVE_OPTION, true, true);
        }

        return ['revisions' => $out, 'act' => $act, 'switch' => (bool) get_option(Hooks::RELEASE_ACTIVE_OPTION, false)];
    }

    /**
     * The way back of «Freigeben» (D-1611, Stefan 01.01.2027): the tick and its date go, in one act; orders and purchases already
     * made stay, only new ones are refused again.
     *
     * @param list<int> $revisions
     */
    public function withdraw(array $revisions): int
    {
        $door    = $this->door ?? ModelDoor::shared();
        $flag    = (int) $this->structure->id('dev_revision_released');
        $when    = (int) $this->structure->id('dev_revision_released_at');
        $changes = array_map(static fn (int $r): array => ['op' => 'set_values', 'record' => (string) $r, 'values' => [(string) $flag => '', (string) $when => '']],
            array_values(array_filter(array_map('intval', $revisions))));

        return $changes === [] ? 0 : (int) (($door->write($changes))['act'] ?? 0);
    }

    /**
     * What the release dialog of one revision shows: its «Version», the whole number proposed for it ('' when it is whole, empty
     * or taken), the numbers of the plan's other revisions, and whether an order, a purchase or a build already points at it —
     * such a revision is not renumbered without Stefan typing the number himself.
     *
     * @return array{version: string, proposed: string, taken: list<string>, in_use: bool}
     */
    public function proposal(int $revision): array
    {
        $field = $this->structure->id('revision_version');

        if ($field === null || $revision <= 0) {
            return ['version' => '', 'proposed' => '', 'taken' => [], 'in_use' => false];
        }

        $door    = $this->door ?? ModelDoor::shared();
        $version = trim((string) ($door->valuesOf([$revision])[$revision][$field][0] ?? ''));
        $taken   = $this->siblingVersions($revision);
        $inUse   = $this->inUse([$revision]) !== [];

        return ['version' => $version, 'proposed' => $inUse ? '' : WholeVersion::next($version, $taken), 'taken' => $taken, 'in_use' => $inUse];
    }

    /** @return list<string> the «Version» of every other revision of the plans this revision belongs to */
    public function siblingVersions(int $revision): array
    {
        $field = $this->structure->id('revision_version');

        if ($field === null) {
            return [];
        }

        $door     = $this->door ?? ModelDoor::shared();
        $referrers = $door->referrersOf([$revision])[$revision] ?? [];
        $nodes    = $referrers === [] ? [] : $door->nodesOf($referrers);
        $board    = (int) $this->structure->id('board');
        $boards   = array_values(array_filter(array_map('intval', $referrers), static fn (int $r): bool => (int) ($nodes[$r] ?? 0) === $board));
        $plans    = $boards === [] ? [] : $door->valuesOf($boards);
        $list     = (int) $this->structure->id('board_revisions');
        $others   = [];

        foreach ($boards as $b) {
            foreach ($plans[$b][$list] ?? [] as $other) {
                if ((int) $other !== $revision) {
                    $others[] = (int) $other;
                }
            }
        }

        $others = array_values(array_unique($others));
        $values = $others === [] ? [] : $door->valuesOf($others);

        return array_values(array_filter(array_map(static fn (int $o): string => trim((string) ($values[$o][$field][0] ?? '')), $others), static fn (string $v): bool => $v !== ''));
    }

    /**
     * @param array<int|string, mixed> $row the revision's values
     * @return array<string, string> the «Version» and the word to write, nothing when the number stays
     */
    private function renumbered(int $revision, string $new, array $row, string $word): array
    {
        $field = $this->structure->id('revision_version');
        $old   = trim((string) ($row[$field ?? 0][0] ?? ''));

        if ($field === null || $new === '' || $new === $old) {
            return [];
        }

        $label   = (int) $this->structure->id('label');
        $renamed = WholeVersion::relabel($word, $old, $new);

        return [(string) $field => $new] + ($renamed === $word || $word === '' ? [] : [(string) $label => $renamed]);
    }

    /** Way back of the transition: the switch off, the filter answers «every» again; the act is taken back with undo_act. */
    public function switchOff(): void
    {
        update_option(Hooks::RELEASE_ACTIVE_OPTION, false, true);
    }

    /**
     * @param list<int>|null $revisions null: every revision
     * @return list<int> the revisions anything but their own build plan points at, in one read (CD-7)
     */
    private function inUse(?array $revisions = null): array
    {
        $door      = $this->door ?? ModelDoor::shared();
        $revisions ??= array_map('intval', array_keys($door->records((int) $this->structure->id('board_revision'))));
        $refs      = $revisions === [] ? [] : $door->referrersOf($revisions);
        $all       = array_values(array_unique(array_merge([], ...array_values($refs))));
        $nodes     = $all === [] ? [] : $door->nodesOf($all);
        $board     = (int) $this->structure->id('board');

        return array_values(array_filter($revisions, static function (int $r) use ($refs, $nodes, $board): bool {
            foreach ($refs[$r] ?? [] as $referrer) {
                if ((int) ($nodes[$referrer] ?? 0) !== $board) {
                    return true;
                }
            }

            return false;
        }));
    }
}
