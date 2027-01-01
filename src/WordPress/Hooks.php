<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Project\ReleaseGate;

/** The module's answers to the other modules and to WordPress, wired once the modeller is there. */
final class Hooks
{
    /** `apply_filters(RELEASED_FILTER, null, ['revisions' => [ids]])` → the released ones, or null for «every». */
    public const RELEASED_FILTER = 'taxmod_dev_released_revisions';

    /** Off until the existing revisions are released once by Stefan's card (bauplan B2); off answers «every». */
    public const RELEASE_ACTIVE_OPTION = 'taxmod_development_release_active';

    /** The project a generated post belongs to, so publishing it can retire the preview without a search. */
    public const PROJECT_META = '_taxmod_dev_project';

    public static function boot(): void
    {
        add_filter(self::RELEASED_FILTER, [self::class, 'released'], 10, 2);
        add_action('transition_post_status', [self::class, 'published'], 10, 3);
        // Stefan 01.01.2027: «Freigegeben» is set by a button on the revision's page, the fields are only shown (D-1334).
        Admin\ReleaseActions::hook();
        // Stefan 26.12.2026 (one project page): the manufacturing opens a project here once the model is ready.
        add_filter('taxmod_dev_project_url', static fn (mixed $given, mixed $project): mixed => is_string($given) && $given !== '' ? $given
            : (Plugin::structure()->isComplete() && current_user_can(DevelopmentRights::DEVELOP) ? Admin\ProjectsPage::url(['projekt' => (int) $project]) : $given), 10, 2);
    }

    /**
     * @param mixed $given
     * @param mixed $args
     * @return list<int>|null
     */
    public static function released(mixed $given, mixed $args): ?array
    {
        if (is_array($given)) {
            return $given;
        }

        $revisions = array_values(array_filter(array_map('absint', (array) (is_array($args) ? ($args['revisions'] ?? []) : []))));
        $active    = (bool) get_option(self::RELEASE_ACTIVE_OPTION, false);
        $field     = Plugin::structure()->id('dev_revision_released');

        if (! $active || $field === null || $revisions === []) {
            return ReleaseGate::released($revisions, [], $active && $field !== null);
        }

        $flags = [];

        // One read for every revision asked (CD-7).
        foreach (ModelDoor::shared()->valuesOf($revisions) as $revision => $row) {
            $flags[(int) $revision] = in_array((string) ($row[$field][0] ?? ''), ['1', 'true'], true);
        }

        return ReleaseGate::released($revisions, $flags, true);
    }

    public static function published(string $new, string $old, \WP_Post $post): void
    {
        $project = (int) get_post_meta($post->ID, self::PROJECT_META, true);

        if ($new !== 'publish' || $old === 'publish' || $project <= 0) {
            return;
        }

        $structure = Plugin::structure();
        (new PostGenerator($structure, new ProjectService($structure, new ThemeTopicSource($structure))))->retirePreview($project, $post->ID);
    }
}
