<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress\Admin;

use Taxmod\WordPress\Admin\ListPage;
use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Project\ReleaseClaim;
use TaxmodDevelopment\WordPress\DevelopmentRights;
use TaxmodDevelopment\WordPress\Plugin;
use TaxmodDevelopment\WordPress\ReleaseService;

/**
 * Stefan 01.01.2027: a revision is released with one button on its page, and taken back with one (D-1611); the two fields are
 * only shown there (D-1334), so nobody ticks them by hand.
 */
final class ReleaseActions
{
    public const RELEASE  = 'taxmod_dev_release_revision';
    public const WITHDRAW = 'taxmod_dev_withdraw_revision';

    /** The modeller's record editor asks which fields a module keeps to itself; a revision's release is this module's. */
    public static function hook(): void
    {
        add_filter('taxmod_claimed_fields', [self::class, 'claimedFields'], 10, 3);
        // Stefan 2027-01-01: the release with its date and button stands in the revision's head (Fertigung asks).
        add_filter('taxmod_mf_revision_head', [self::class, 'headFacts'], 10, 2);
    }

    public static function boot(): void
    {
        add_action('admin_post_' . self::RELEASE, ListPage::acting([self::class, 'release']));
        add_action('admin_post_' . self::WITHDRAW, ListPage::acting([self::class, 'withdraw']));
    }

    /** @return array<int, array{label: string, url: string}> */
    public static function claimedFields(mixed $claims, int $recordId = 0, int $nodeId = 0): array
    {
        $claims    = is_array($claims) ? $claims : [];
        $structure = Plugin::structure();

        if ($recordId <= 0 || ! $structure->isComplete() || $nodeId !== (int) $structure->id('board_revision')) {
            return $claims;
        }

        $flag     = (int) $structure->id('dev_revision_released');
        $when     = (int) $structure->id('dev_revision_released_at');
        $released = ReleaseClaim::isReleased(ModelDoor::shared()->valuesOf([$recordId])[$recordId][$flag][0] ?? '');
        $action   = $released ? self::WITHDRAW : self::RELEASE;
        $url      = current_user_can(DevelopmentRights::DEVELOP) ? self::url($action, $recordId) : '';

        return ReleaseClaim::claims($flag, $when, $released, $url, __('Release', 'taxmod-development'), __('Take back the release', 'taxmod-development'), __('Set by «Release»', 'taxmod-development')) + $claims;
    }

    /**
     * «Freigegeben: ja · 01.01.2027 20:45 [Freigabe zurücknehmen]» or «nein [Freigeben]» for the revision's head.
     *
     * @return list<array{0: string, 1: string, 2: int}>
     */
    public static function headFacts(mixed $facts, mixed $revision = 0): array
    {
        $facts     = is_array($facts) ? $facts : [];
        $revision  = (int) $revision;
        $structure = Plugin::structure();

        if ($revision <= 0 || ! $structure->isComplete()) {
            return $facts;
        }

        $flag     = (int) $structure->id('dev_revision_released');
        $when     = (int) $structure->id('dev_revision_released_at');
        $row      = ModelDoor::shared()->valuesOf([$revision])[$revision] ?? [];
        $released = ReleaseClaim::isReleased($row[$flag][0] ?? '');
        $date     = $released ? ReleaseClaim::shownDate((string) ($row[$when][0] ?? '')) : '';
        $button   = ! current_user_can(DevelopmentRights::DEVELOP) ? ''
            : ' ' . ($released
                ? ListPage::button(__('Take back the release', 'taxmod-development'), self::url(self::WITHDRAW, $revision), icon: ListPage::ICON_UNDO)
                : ListPage::button(__('Release', 'taxmod-development'), self::url(self::RELEASE, $revision), icon: 'yes'));

        $facts[] = [__('Released', 'taxmod-development'), esc_html($released ? __('yes', 'taxmod-development') : __('no', 'taxmod-development')) . ($date === '' ? '' : ' · ' . esc_html($date)) . $button, $flag];

        return $facts;
    }

    public static function url(string $action, int $revision): string
    {
        return add_query_arg(['action' => $action, 'revision' => $revision, '_wpnonce' => wp_create_nonce($action . $revision)], admin_url('admin-post.php'));
    }

    public static function release(): string
    {
        $revision = self::revision(self::RELEASE);
        (new ReleaseService(Plugin::structure()))->release([$revision], false, false);

        return self::back();
    }

    public static function withdraw(): string
    {
        $revision = self::revision(self::WITHDRAW);
        (new ReleaseService(Plugin::structure()))->withdraw([$revision]);

        return self::back();
    }

    private static function revision(string $action): int
    {
        $revision = absint($_GET['revision'] ?? 0);

        if ($revision <= 0 || ! current_user_can(DevelopmentRights::DEVELOP) || ! wp_verify_nonce((string) ($_GET['_wpnonce'] ?? ''), $action . $revision)) {
            ListPage::fail(__('You may not do this.', 'taxmod-development'), self::back());
        }

        return $revision;
    }

    /** Back to the revision's page the button stood on. */
    private static function back(): string
    {
        return (string) wp_validate_redirect((string) wp_get_referer(), admin_url('admin.php?page=taxmod-lager-modul'));
    }
}
