<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use TaxmodDevelopment\Core\Structure;

/** Wires the module into WordPress: the modeller gate, the right, the structure option and the page in the logistics frame. */
final class Plugin
{
    /** A plain string, read before the modeller is loaded (outage of 26.11.2026). */
    public const MIN_MODELLER = '1.9.0';

    /** Remembers for which release this module's roles went into the modeller's role table (D-1394). */
    public const ROLES_SHARED = 'taxmod_development_roles_shared';

    public const PAGE = 'taxmod-entwicklung';

    public function boot(): void
    {
        add_action('plugins_loaded', [$this, 'bootWhenModellerIsThere']);
    }

    public function bootWhenModellerIsThere(): void
    {
        // Asked by version, not by loading the classes (D-1422).
        if (! class_exists(\Taxmod\WordPress\Plugin::class, false) || version_compare(\Taxmod\WordPress\Plugin::VERSION, self::MIN_MODELLER, '<')) {
            add_action('admin_notices', static function (): void {
                echo '<div class="notice notice-error"><p>' . esc_html(sprintf(/* translators: %s: oldest supported Taxonomy Modeller version */ __('Taxmod Development needs the active Taxonomy Modeller %s or newer.', 'taxmod-development'), self::MIN_MODELLER)) . '</p></div>';
            });

            return;
        }

        DevelopmentRights::boot();
        // D-1394: the roles this module reads, so the modeller can list the ones this site has not set.
        add_filter('taxmod_roles', [self::class, 'declareRoles']);
        add_action('admin_init', [self::class, 'shareRoles']);
        add_filter('taxmod_logistics_pages', [self::class, 'pages']);
        Hooks::boot();
        EditorSidebar::boot();
        TopicTestSteps::boot();
        add_action('wp_abilities_api_init', static fn () => (new DevelopmentAbility())->register());

        if (is_admin() && str_ends_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), 'admin-post.php')) {
            Admin\ProjectActions::boot();
            Admin\ReleaseActions::boot();
        }
    }

    /**
     * @param mixed $declared
     * @return list<array<string, mixed>>
     */
    public static function declareRoles(mixed $declared): array
    {
        $declared = is_array($declared) ? $declared : [];

        foreach (Structure::declared() as $group => $keys) {
            foreach ($keys as $key) {
                $declared[] = ['module' => 'development', 'group' => $group, 'key' => $key, 'required' => true];
            }
        }

        return $declared;
    }

    /** Offers `roles-live.json` to the modeller's role table once per release; nothing set there is overwritten. */
    public static function shareRoles(): void
    {
        if (! did_action('init') || get_option(self::ROLES_SHARED) === TAXMOD_DEVELOPMENT_VERSION || ! current_user_can(DevelopmentRights::DEVELOP)) {
            return;
        }

        $file  = dirname(__DIR__, 2) . '/roles-live.json';
        $roles = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (is_array($roles)) {
            $conflicts = \Taxmod\WordPress\ModelDoor::adoptRoles($roles);

            if ($conflicts !== []) {
                error_log('Taxmod Development: roles set differently in the modeller: ' . wp_json_encode($conflicts));
            }
        }

        update_option(self::ROLES_SHARED, TAXMOD_DEVELOPMENT_VERSION, true);
    }

    /**
     * A site option with its fambach.net default from `site-live.json`, taken over the first time it is read and never over what
     * the site set (Sonoff test 29.12.2026: offered only on an admin page load, a post made through the API missed the AI note).
     */
    public static function siteOption(string $name): int
    {
        $held = get_option($name, null);

        if ($held !== null) {
            return (int) $held;
        }

        $file    = dirname(__DIR__, 2) . '/site-live.json';
        $options = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        $value   = is_array($options) ? (int) ($options[$name] ?? 0) : 0;

        add_option($name, $value);

        return $value;
    }

    public static function structure(): Structure
    {
        // Also outside an admin page (a post made through the API, Sonoff test 29.12.2026: new roles were missing).
        self::shareRoles();

        $map = \Taxmod\WordPress\ModelDoor::roles();
        $ids = [];

        foreach (Structure::declared() as $group => $keys) {
            foreach ($keys as $key) {
                $ids[$key] = $map->find($group, $key) ?? 0;
            }
        }

        return Structure::fromArray($ids);
    }

    /**
     * `taxmod_logistics_pages`: «Entwicklung › Projekte» inside the area Manufacturing until the stock names an area of its own.
     *
     * @param mixed $pages
     * @return list<array<string, mixed>>
     */
    public static function pages(mixed $pages): array
    {
        $pages   = is_array($pages) ? $pages : [];
        // Stefan 28.12.2026: «Entwicklung › Projekte» — the one project list; the manufacturing keeps no list of projects of its own.
        $pages[] = [
            'slug'       => self::PAGE,
            'label'      => __('Projects', 'taxmod-development'),
            'area'       => 'production',
            'path'       => [__('Development', 'taxmod-development')],
            // The stock orders the area by position: «Entwicklung» first (Projekte 10, Revisionen 20), the manufacturing from 30 on.
            'position'   => 10,
            'capability' => DevelopmentRights::DEVELOP,
            'render'     => static fn (): string => (new Admin\ProjectsPage(self::structure()))->render(),
        ];

        return $pages;
    }
}
