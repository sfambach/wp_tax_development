<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress\Admin;

use Taxmod\Core\Description\InputKind;
use Taxmod\WordPress\Admin\ListPage;
use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Project\ReleaseClaim;
use TaxmodDevelopment\Core\Project\WholeVersion;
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
    /** The form the release dialog sends with; it stands at the foot of the page, as the head's facts may hold no form. */
    public const FORM     = 'taxmod-dev-release-form';

    private static int $dialogFor = 0;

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
                : self::dialog($revision));

        $facts[] = [__('Released', 'taxmod-development'), esc_html($released ? __('yes', 'taxmod-development') : __('no', 'taxmod-development')) . ($date === '' ? '' : ' · ' . esc_html($date)) . $button, $flag];

        return $facts;
    }

    /**
     * Stefan 01.01.2027: «Freigeben» asks first — with the whole number proposed for the revision («0.4» → «1.0»), which he may
     * change or clear; a revision already ordered or built keeps its number unless he types one.
     */
    private static function dialog(int $revision): string
    {
        $proposal = (new ReleaseService(Plugin::structure()))->proposal($revision);
        $hint     = $proposal['in_use']
            ? __('Already ordered, bought or built: the number stays unless you type a new one here.', 'taxmod-development')
            : ($proposal['proposed'] !== ''
                ? sprintf(/* translators: %s: the current version */ __('Now %s. Released, a revision carries a whole number.', 'taxmod-development'), $proposal['version'])
                : __('The number stays as it is.', 'taxmod-development'));
        // The head's facts are a paragraph: the dialog holds only phrasing content, its fields go with the form at the page's foot.
        $body     = '<label>' . esc_html__('Version', 'taxmod-development') . ' '
            . ListPage::field(InputKind::Line, 'version', $proposal['proposed'] !== '' ? $proposal['proposed'] : $proposal['version'], ['size' => 12, 'form' => self::FORM]) . '</label>'
            . '<span class="description">' . esc_html($hint) . '</span>'
            . '<span class="description">' . esc_html__('The print on the board and the name of the Gerber files often still carry the old number.', 'taxmod-development') . '</span>';

        if (self::$dialogFor === 0) {
            add_action('admin_footer', [self::class, 'form']);
        }

        self::$dialogFor = $revision;

        return ListPage::dialogAction('taxmod-dev-release', __('Release', 'taxmod-development'), __('Release: revision', 'taxmod-development'), $body,
            'do', 'release', __('Release', 'taxmod-development'), form: self::FORM, icon: 'yes', tooltip: __('Release', 'taxmod-development'));
    }

    /** The release dialog's form, at the foot of the page. */
    public static function form(): void
    {
        $revision = self::$dialogFor;

        if ($revision <= 0) {
            return;
        }

        echo '<form id="' . esc_attr(self::FORM) . '" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . '<input type="hidden" name="action" value="' . esc_attr(self::RELEASE) . '">'
            . '<input type="hidden" name="revision" value="' . esc_attr((string) $revision) . '">'
            . '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce(self::RELEASE . $revision)) . '">'
            . wp_referer_field(false)
            . '</form>';
    }

    public static function url(string $action, int $revision): string
    {
        return add_query_arg(['action' => $action, 'revision' => $revision, '_wpnonce' => wp_create_nonce($action . $revision)], admin_url('admin-post.php'));
    }

    public static function release(): string
    {
        $revision = self::revision(self::RELEASE);
        $service  = new ReleaseService(Plugin::structure());
        $version  = trim(sanitize_text_field(wp_unslash((string) ($_POST['version'] ?? ''))));

        // «Ist die Nummer vergeben, nichts ändern»: a number another revision of the plan carries is refused, never written twice.
        if ($version !== '' && WholeVersion::isTaken($version, $service->siblingVersions($revision))) {
            ListPage::fail(sprintf(/* translators: %s: the version */ __('Another revision of this plan is already %s.', 'taxmod-development'), $version), self::back());
        }

        $service->release([$revision], false, false, $version === '' ? [] : [$revision => $version]);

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
        $revision = absint($_REQUEST['revision'] ?? 0);

        if ($revision <= 0 || ! current_user_can(DevelopmentRights::DEVELOP) || ! wp_verify_nonce((string) ($_REQUEST['_wpnonce'] ?? ''), $action . $revision)) {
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
