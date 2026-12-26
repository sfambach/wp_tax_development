<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress\Admin;

use Taxmod\WordPress\Admin\ListPage;
use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Structure;
use TaxmodDevelopment\WordPress\DevelopmentRights;
use TaxmodDevelopment\WordPress\Plugin;
use TaxmodDevelopment\WordPress\PostGenerator;
use TaxmodDevelopment\WordPress\ProjectService;
use TaxmodDevelopment\WordPress\SettingTopicSource;

/** The admin-post handlers of the project page: preview without a post, generate the post, create the preview post. */
final class ProjectActions
{
    public static function boot(): void
    {
        add_action('admin_post_' . ProjectsPage::GENERATE, ListPage::acting([self::class, 'generate']));
        add_action('admin_post_' . ProjectsPage::PREVIEW_POST, ListPage::acting([self::class, 'previewPost']));
        add_action('admin_post_' . ProjectsPage::SHOW, [self::class, 'show']);
        add_action('admin_post_' . ProjectsPage::SUCCESSOR, ListPage::acting([self::class, 'successor']));
    }

    public static function generate(): string
    {
        $project = self::project(ProjectsPage::GENERATE);
        $s       = Plugin::structure();
        $result  = self::generator($s)->generate($project, self::title($s, $project), self::markup($s, $project), false);

        if ($result['post'] === 0) {
            throw new \RuntimeException(sprintf(/* translators: %s: section headings */ __('Required sections are empty: %s', 'taxmod-development'), implode(', ', $result['missing'])));
        }

        return add_query_arg(['post' => $result['post'], 'action' => 'edit'], admin_url('post.php'));
    }

    public static function previewPost(): string
    {
        $project = self::project(ProjectsPage::PREVIEW_POST);
        $s       = Plugin::structure();
        $desc    = (int) $s->id('description');
        $images  = (int) $s->id('images');
        $row     = ModelDoor::shared()->valuesOf([$project])[$project] ?? [];
        $image   = (int) ($row[$images][0] ?? 0);
        $post    = self::generator($s)->preview($project, self::name($s, $project), (string) ($row[$desc][0] ?? ''), $image, false);

        if ($post === 0) {
            throw new \RuntimeException(__('A preview post needs a description and a picture.', 'taxmod-development'));
        }

        return add_query_arg(['post' => $post, 'action' => 'edit'], admin_url('post.php'));
    }

    public static function successor(): string
    {
        $project = self::project(ProjectsPage::SUCCESSOR);
        $s       = Plugin::structure();
        $next    = (new \TaxmodDevelopment\WordPress\SuccessorService($s))->create($project);

        return ProjectsPage::url(['projekt' => $next['project'], 'ansicht' => 'bearbeiten']);
    }

    /** The post as it would be, in the theme's styles, without a post (noindex, signed-in only). */
    public static function show(): void
    {
        $project = self::project(ProjectsPage::SHOW);
        $s       = Plugin::structure();

        \TaxmodDevelopment\WordPress\Front\PreviewDocument::send(self::title($s, $project), (new ProjectService($s, new SettingTopicSource($s)))->markup($project, self::markup($s, $project)));
    }

    private static function project(string $action): int
    {
        $project = absint($_GET['projekt'] ?? 0);

        if ($project <= 0 || ! current_user_can(DevelopmentRights::DEVELOP) || ! wp_verify_nonce((string) ($_GET['_wpnonce'] ?? ''), $action . $project)) {
            ListPage::fail(__('You may not do this.', 'taxmod-development'), ProjectsPage::url());
        }

        return $project;
    }

    private static function generator(Structure $s): PostGenerator
    {
        return new PostGenerator($s, new ProjectService($s, new SettingTopicSource($s)));
    }

    private static function name(Structure $s, int $project): string
    {
        $label = (int) $s->id('label');

        return (string) (ModelDoor::shared()->firstValuesOf([$project], [$label])[$project][$label] ?? '#' . $project);
    }

    /** «<Titel-Präfix der Projektart> <Name>», e.g. «Retro Projekt – RTC8088». */
    public static function title(Structure $s, int $project): string
    {
        $typeOf = (int) $s->id('dev_project_type_of');
        $prefix = (int) $s->id('dev_type_title_prefix');
        $door   = ModelDoor::shared();
        $type   = (int) ($door->valuesOf([$project])[$project][$typeOf][0] ?? 0);
        $pre    = $type > 0 ? trim((string) ($door->firstValuesOf([$type], [$prefix])[$type][$prefix] ?? '')) : '';

        return ($pre === '' ? '' : $pre . ' ') . self::name($s, $project);
    }

    /**
     * The blocks the boundary owns, per data section: the project's record, live (§7: data are never copied).
     *
     * @return array<string, string>
     */
    public static function markup(Structure $s, int $project): array
    {
        $out = [];

        foreach ((new ProjectService($s, new SettingTopicSource($s)))->outline($project)->sections as $section) {
            if ($section->form === 'data') {
                $out[$section->key] = '<!-- wp:taxmod/record {"record":' . $project . '} /-->';
            }
        }

        return $out;
    }
}
