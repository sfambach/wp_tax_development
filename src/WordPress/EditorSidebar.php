<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

/**
 * B6: the block editor's sidebar «Aus Entwicklung einfügen» (§7 of the concept): the sections of the post's project, each
 * insertable at the cursor as the generator would write it, checksum included.
 */
final class EditorSidebar
{
    public const ROUTE = 'taxmod-development/v1';

    public static function boot(): void
    {
        add_action('enqueue_block_editor_assets', [self::class, 'enqueue']);
        add_action('rest_api_init', [self::class, 'routes']);
        add_action('init', static fn () => register_post_meta('post', Hooks::PROJECT_META, ['type' => 'integer', 'single' => true, 'show_in_rest' => false]));
    }

    public static function enqueue(): void
    {
        if (! current_user_can(DevelopmentRights::DEVELOP)) {
            return;
        }

        $file = dirname(__DIR__, 2) . '/assets/editor-sidebar.js';
        wp_enqueue_script('taxmod-development-sidebar', plugins_url('assets/editor-sidebar.js', dirname(__DIR__, 2) . '/wp_tax_development.php'),
            ['wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-blocks', 'wp-api-fetch', 'wp-i18n'], (string) filemtime($file), true);
        wp_set_script_translations('taxmod-development-sidebar', 'taxmod-development', dirname(__DIR__, 2) . '/languages');
    }

    public static function routes(): void
    {
        register_rest_route(self::ROUTE, '/post/(?P<post>\d+)/sections', [
            'methods'             => 'GET',
            'permission_callback' => static fn (\WP_REST_Request $r): bool => current_user_can(DevelopmentRights::DEVELOP) && current_user_can('edit_post', (int) $r['post']),
            'callback'            => [self::class, 'sections'],
        ]);
    }

    /** @return array{project: int, sections: list<array{key: string, heading: string, form: string, markup: string}>} */
    public static function sections(\WP_REST_Request $request): array
    {
        $project = (int) get_post_meta((int) $request['post'], Hooks::PROJECT_META, true);

        if ($project <= 0) {
            return ['project' => 0, 'sections' => []];
        }

        $s        = Plugin::structure();
        $service  = new ProjectService($s, new SettingTopicSource($s));
        $outline  = $service->outline($project);
        $texts    = array_map(static fn (array $t): string => $t['text'], $service->texts($project));
        $markup   = Admin\ProjectActions::markup($s, $project);
        $renderer = new \TaxmodDevelopment\Core\Template\Renderer();
        $out      = [];

        foreach ($outline->sections as $section) {
            $one = $renderer->render(\TaxmodDevelopment\Core\Template\Outline::compose([[$section]]), $texts, $markup);

            if ($one !== '') {
                $out[] = ['key' => $section->key, 'heading' => $section->heading, 'form' => $section->form, 'markup' => $one];
            }
        }

        return ['project' => $project, 'sections' => $out];
    }
}
