<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use TaxmodDevelopment\Core\Structure;

/** Wires the module into WordPress: the modeller gate, the right, the structure option and the page in the logistics frame. */
final class Plugin
{
    /** A plain string, read before the modeller is loaded (outage of 26.11.2026). */
    public const MIN_MODELLER = '1.9.0';

    public const STRUCTURE_OPTION = 'taxmod_development_structure';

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
        add_action('admin_init', [self::class, 'registerSettings']);
        add_action('rest_api_init', [self::class, 'registerSettings']);
        add_filter('taxmod_logistics_pages', [self::class, 'pages']);
    }

    public static function registerSettings(): void
    {
        register_setting('taxmod_development', self::STRUCTURE_OPTION, [
            'type'              => 'object',
            'show_in_rest'      => ['schema' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']]],
            'sanitize_callback' => static fn (mixed $value): array => is_array($value) ? array_map('absint', array_filter($value, 'is_numeric')) : [],
            'default'           => [],
        ]);
    }

    public static function structure(): Structure
    {
        $stored = get_option(self::STRUCTURE_OPTION, []);

        if (is_array($stored) && $stored !== []) {
            return Structure::fromArray($stored);
        }

        $file = dirname(__DIR__, 2) . '/structure-live.json';
        $live = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;

        return Structure::fromArray(is_array($live) ? $live : []);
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
        $pages[] = [
            'slug'       => self::PAGE,
            'label'      => __('Projects', 'taxmod-development'),
            'area'       => 'production',
            'path'       => [__('Development', 'taxmod-development')],
            'capability' => DevelopmentRights::DEVELOP,
            'render'     => static fn (): string => (new Admin\ProjectsPage(self::structure()))->render(),
        ];

        return $pages;
    }
}
