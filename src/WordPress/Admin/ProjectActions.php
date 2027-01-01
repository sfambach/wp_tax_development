<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress\Admin;

use Taxmod\WordPress\Admin\ListPage;
use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Project\Media;
use TaxmodDevelopment\Core\Structure;
use TaxmodDevelopment\Core\Template\SiteMarkup;
use TaxmodDevelopment\WordPress\DevelopmentRights;
use TaxmodDevelopment\WordPress\Plugin;
use TaxmodDevelopment\WordPress\PostGenerator;
use TaxmodDevelopment\WordPress\ProjectService;
use TaxmodDevelopment\WordPress\ThemeTopicSource;

/** The admin-post handlers of the project page: preview without a post, generate the post, create the preview post. */
final class ProjectActions
{
    /** The fields of a project that are the post's own content, never shown among its facts. */
    private const NOT_FACTS = ['description', 'images', 'dev_project_texts', 'dev_project_links', 'project_sources', 'dev_project_posts', 'dev_project_preview', 'dev_project_motivation', 'dev_project_type_of'];

    /** The project's record without the fields that are the post's own content (taxmod/record «all except», D-1214). */
    private static function projectFacts(Structure $s, int $project): string
    {
        $hide = array_values(array_filter(array_map(static fn (string $role): int => (int) $s->id($role), self::NOT_FACTS)));

        return '<!-- wp:taxmod/record ' . wp_json_encode(['record' => $project, 'rowFields' => implode(', ', $hide), 'excludeFields' => true]) . ' /-->';
    }

    /** The reusable block ahead of the sources («KI-Hinweis» on fambach.net, Stefan's posts since 2026); 0 leaves it out. */
    public const AI_NOTE_OPTION = 'taxmod_development_ai_note';

    public static function boot(): void
    {
        add_action('admin_post_' . ProjectsPage::GENERATE, ListPage::acting([self::class, 'generate']));
        add_action('admin_post_' . ProjectsPage::PREVIEW_POST, ListPage::acting([self::class, 'previewPost']));
        add_action('admin_post_' . ProjectsPage::SHOW, [self::class, 'show']);
        add_action('admin_post_' . ProjectsPage::SUCCESSOR, ListPage::acting([self::class, 'successor']));
        add_action('admin_post_' . ProjectsPage::TO_BOARD, ListPage::acting([self::class, 'toBoard']));
        add_action('admin_post_' . ProjectsPage::TO_BOARD_UNDO, ListPage::acting([self::class, 'toBoardUndo']));
        add_action('admin_post_' . ProjectList::CREATE, ListPage::acting([self::class, 'create']));
        add_action('admin_post_' . ProjectList::BULK, ListPage::acting([self::class, 'bulk']));
    }

    /** «+ Neues Projekt»: the project with its name and type in one act, then its page opens to be filled in. */
    public static function create(): string
    {
        if (! current_user_can(DevelopmentRights::DEVELOP)) {
            ListPage::fail(__('You may not do this.', 'taxmod-development'), ProjectsPage::url());
        }

        check_admin_referer(ProjectList::CREATE);
        $s    = Plugin::structure();
        $name = trim(sanitize_text_field(wp_unslash((string) ($_POST['name'] ?? ''))));
        $type = absint($_POST['type'] ?? 0);

        if ($name === '') {
            throw new \DomainException(__('Give the project a name.', 'taxmod-development'));
        }

        $values = [(string) $s->id('label') => $name];

        if ($type > 0 && isset((new ProjectList($s))->types()[$type])) {
            $values[(string) $s->id('dev_project_type_of')] = (string) $type;
        }

        $answer  = ModelDoor::shared()->write([['op' => 'create_record', 'ref' => 'p', 'node' => (string) $s->id('project'), 'values' => $values]]);
        $project = (int) ($answer['refs']['p'] ?? 0);

        return $project > 0 ? ProjectsPage::url(['projekt' => $project, 'ansicht' => 'bearbeiten']) : ProjectsPage::url();
    }

    /**
     * The bulk bar of «Projekte» (Stefan 01.01.2027): «Beitrag erzeugen» or «Preview anlegen» for each ticked project, as its page
     * does; a project that cannot (empty required sections, no description or picture) stays and is named, the others go on.
     */
    public static function bulk(): string
    {
        $back = wp_validate_redirect(esc_url_raw(wp_unslash((string) ($_POST['zurueck'] ?? ''))), ProjectsPage::url());
        $back = remove_query_arg([ProjectList::DONE, ProjectList::LEFT], $back);
        $act  = sanitize_key(wp_unslash((string) ($_POST['bulk'] ?? '')));

        if (! ListPage::mayAct(ProjectList::bulkActions(), $act)) {
            ListPage::fail(__('You may not do this.', 'taxmod-development'), $back);
        }

        ListPage::nonce(ProjectList::BULK);
        $projects = array_values(array_unique(array_filter(array_map('absint', (array) wp_unslash($_POST['selected'] ?? [])))));

        if ($projects === []) {
            ListPage::fail(__('Tick at least one project.', 'taxmod-development'), $back);
        }

        $s    = Plugin::structure();
        $done = [];
        $left = [];

        foreach ($projects as $project) {
            try {
                $post = $act === ProjectList::BULK_GENERATE
                    ? self::generator($s)->generate($project, self::title($s, $project), self::data($s, $project), false)['post']
                    : self::previewOf($s, $project);
            } catch (\RuntimeException) {
                $post = 0;
            }

            if ($post > 0) {
                $done[] = (int) $post;
            } else {
                $left[] = $project;
            }
        }

        return add_query_arg(array_filter([ProjectList::DONE => implode(',', $done), ProjectList::LEFT => implode(',', $left)]), $back);
    }

    public static function generate(): string
    {
        $project = self::project(ProjectsPage::GENERATE);
        $s       = Plugin::structure();
        $result  = self::generator($s)->generate($project, self::title($s, $project), self::data($s, $project), false);

        if ($result['post'] === 0) {
            throw new \RuntimeException(sprintf(/* translators: %s: section headings */ __('Required sections are empty: %s', 'taxmod-development'), implode(', ', $result['missing'])));
        }

        return add_query_arg(['post' => $result['post'], 'action' => 'edit'], admin_url('post.php'));
    }

    public static function previewPost(): string
    {
        $project = self::project(ProjectsPage::PREVIEW_POST);
        $post    = self::previewOf(Plugin::structure(), $project);

        if ($post === 0) {
            throw new \RuntimeException(__('A preview post needs a description and a picture.', 'taxmod-development'));
        }

        return add_query_arg(['post' => $post, 'action' => 'edit'], admin_url('post.php'));
    }

    /** The preview post of a project from its description and first picture; 0 without them. */
    private static function previewOf(Structure $s, int $project): int
    {
        $desc   = (int) $s->id('description');
        $images = (int) $s->id('images');
        $row    = ModelDoor::shared()->valuesOf([$project])[$project] ?? [];
        $image  = Media::id((string) ($row[$images][0] ?? ''));

        return self::generator($s)->preview($project, self::name($s, $project), (string) ($row[$desc][0] ?? ''), $image, false);
    }

    /** The post's markup with every data block after its source. */
    public static function content(Structure $s, int $project): string
    {
        $data = self::data($s, $project);

        return (new ProjectService($s, new ThemeTopicSource($s)))->markup($project, $data['markup'], $data['revisions'], $data['key'], $data['facts']);
    }

    public static function successor(): string
    {
        $project = self::project(ProjectsPage::SUCCESSOR);
        $s       = Plugin::structure();
        $next    = (new \TaxmodDevelopment\WordPress\SuccessorService($s))->create($project);

        return ProjectsPage::url(['projekt' => $next['project'], 'ansicht' => 'bearbeiten']);
    }

    /** «In Platine überführen»: back on the project, which now shows its first revision. */
    public static function toBoard(): string
    {
        $project = self::project(ProjectsPage::TO_BOARD);
        (new \TaxmodDevelopment\WordPress\BoardConversionService(Plugin::structure()))->convert($project);

        return ProjectsPage::url(['projekt' => $project]);
    }

    public static function toBoardUndo(): string
    {
        $project = self::project(ProjectsPage::TO_BOARD_UNDO);
        (new \TaxmodDevelopment\WordPress\BoardConversionService(Plugin::structure()))->undo($project);

        return ProjectsPage::url(['projekt' => $project]);
    }

    /** The post as it would be, in the theme's styles, without a post (noindex, signed-in only). */
    public static function show(): void
    {
        $project = self::project(ProjectsPage::SHOW);
        $s       = Plugin::structure();

        \TaxmodDevelopment\WordPress\Front\PreviewDocument::send(self::title($s, $project), self::content($s, $project));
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
        return new PostGenerator($s, new ProjectService($s, new ThemeTopicSource($s)));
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
     * The blocks the boundary owns, per data section, after its building block's «Datenquelle» (§7: data are never copied):
     * the project, its device, or its revisions — the newest released one open, the older ones folded.
     *
     * @return array{markup: array<string, string>, revisions: list<\TaxmodDevelopment\Core\Template\Revision>, key: string, facts: array<string, array{price: ?float, minutes: ?float}>, featured: int}
     */
    public static function data(Structure $s, int $project): array
    {
        $door     = ModelDoor::shared();
        $outline  = (new ProjectService($s, new ThemeTopicSource($s)))->outline($project)->sections;
        $sections = array_values(array_filter($outline, static fn ($x): bool => $x->form === 'data'));
        $blocks   = array_values(array_filter(array_map(static fn ($x): int => str_starts_with($x->key, 'b') ? (int) substr($x->key, 1) : 0, $sections)));
        $source   = (int) $s->id('dev_block_source');
        $sources  = $blocks === [] ? [] : $door->firstValuesOf($blocks, [$source]);
        $row      = $door->valuesOf([$project])[$project] ?? [];
        $device   = (int) ($row[(int) $s->id('dev_project_device')][0] ?? 0);
        $record   = static fn (int $id): string => '<!-- wp:taxmod/record {"record":' . $id . '} /-->';
        $out      = ['markup' => [], 'revisions' => [], 'key' => '', 'facts' => [], 'featured' => 0];

        foreach ($sections as $section) {
            $block = str_starts_with($section->key, 'b') ? (int) substr($section->key, 1) : 0;
            $kind  = $s->sourceOf(($v = (int) ($sources[$block][$source] ?? 0)) > 0 ? $v : null);

            if ($kind === 'revision' && $out['key'] === '') {
                $out['key']       = $section->key;
                $out['revisions'] = self::revisions($s, $project, $out['markup'], $record);
            } elseif ($kind === 'device') {
                // Without a device the section has nothing to show (Earth 29.12.: the project's own record with raw texts, «media:…»).
                if ($device > 0) {
                    $out['markup'][$section->key] = $record($device);
                }
            } elseif ($kind === 'project') {
                // «Fakten» of a bought device are the device's (Sonoff 29.12.: material 67989); without one only the project's facts —
                // its texts, pictures, links, sources and posts are the post itself, not facts (Earth 29.12.: raw texts, «media:…»).
                $out['markup'][$section->key] = $device > 0 ? $record($device) : self::projectFacts($s, $project);
            }
        }

        $out['facts']    = self::facts($s, $project, $outline);
        $out['markup']   = self::site($s, $project, $outline, $row) + $out['markup'];
        $out['featured'] = self::featured($s, $project);

        return $out;
    }

    /**
     * Gallery, pictures per section, sources with «Weitere Quellen», logbook and AI note (Sonoff test 29.12.2026).
     *
     * @param list<\TaxmodDevelopment\Core\Template\Section> $outline
     * @param array<int, list<string>>                         $row the project's values
     * @return array<string, string>
     */
    private static function site(Structure $s, int $project, array $outline, array $row): array
    {
        $texts    = (new ProjectService($s, new ThemeTopicSource($s)))->texts($project);
        // The first picture is the featured image (the perspective view, Stefan 19.12.): never again in the gallery.
        $images   = Media::ids($row[(int) $s->id('images')] ?? []);
        $material = self::materialPictures($s, $project);
        $ids      = array_values(array_unique(array_merge($images, $material, ...array_values(array_map(static fn (array $t): array => $t['images'], $texts)))));
        $pictures = [];

        foreach ($ids as $id) {
            $url = $id > 0 ? wp_get_attachment_image_url($id, 'large') : false;

            if ($url !== false) {
                $pictures[$id] = ['id' => $id, 'url' => $url, 'alt' => (string) get_post_meta($id, '_wp_attachment_image_alt', true), 'caption' => (string) wp_get_attachment_caption($id)];
            }
        }

        $note = Plugin::siteOption(self::AI_NOTE_OPTION);
        $note = $note > 0 && get_post_type($note) === 'wp_block' ? $note : 0;

        $user = wp_get_current_user();

        $first = (int) ($material[0] ?? $images[0] ?? 0);

        return SiteMarkup::build($outline, $texts, array_slice($images, 1), $pictures, self::links($s, $row), $note, wp_date('d.m.Y'), (string) $user->display_name, time(), $first, $material);
    }

    /**
     * The featured image: the first picture of the finished material of the shown revision, else the project's first picture.
     */
    public static function featured(Structure $s, int $project): int
    {
        $row = ModelDoor::shared()->valuesOf([$project])[$project] ?? [];

        return (int) (self::materialPictures($s, $project)[0] ?? Media::ids($row[(int) $s->id('images')] ?? [])[0] ?? 0);
    }

    /**
     * Stefan 29.12.2026 (card «Fertig, dann Platine»): a board project's gallery shows the pictures of the finished material, then
     * those of the bare board, each in its own order, of the newest released revision (else the newest). Pictures are kept at the
     * materials only; nothing is copied into the project.
     *
     * @return list<int>
     */
    private static function materialPictures(Structure $s, int $project): array
    {
        static $seen = [];

        return $seen[$project] ??= self::readMaterialPictures($s, $project);
    }

    /** @return list<int> */
    private static function readMaterialPictures(Structure $s, int $project): array
    {
        $door   = ModelDoor::shared();
        $boards = array_map('intval', ($door->valuesOf([$project])[$project] ?? [])[(int) $s->id('project_boards')] ?? []);
        $revs   = [];

        foreach ($boards === [] ? [] : $door->valuesOf($boards) as $values) {
            array_push($revs, ...array_map('intval', $values[(int) $s->id('board_revisions')] ?? []));
        }

        if ($revs === []) {
            return [];
        }

        $revs   = array_reverse($revs);
        $flag   = (int) $s->id('dev_revision_released');
        $values = $door->valuesOf($revs);
        $shown  = $revs[0];

        foreach ($revs as $rev) {
            if (in_array((string) ($values[$rev][$flag][0] ?? ''), ['1', 'true'], true)) {
                $shown = $rev;
                break;
            }
        }

        $images = (int) $s->id('images');
        $out    = [];

        foreach (['assembled_revision', 'bare_board_revision'] as $role) {
            $field = (int) $s->id($role);
            $mats  = $field > 0 ? $door->referrers([$shown], $field) : [];

            foreach ($mats === [] ? [] : $door->valuesOf($mats) as $mat) {
                array_push($out, ...Media::ids($mat[$images] ?? []));
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * The project's «Links» (address + caption) and its entries in the list of sources (website + name).
     *
     * @param array<int, list<string>> $row
     * @return list<array{url: string, title: string}>
     */
    private static function links(Structure $s, array $row): array
    {
        $pairs = [
            [(int) $s->id('dev_project_links'), (int) $s->id('dev_medium_address'), (int) $s->id('dev_medium_caption')],
            [(int) $s->id('project_sources'), (int) $s->id('source_website'), (int) $s->id('label')],
        ];
        $want  = [];

        foreach ($pairs as [$field, , ]) {
            $want = [...$want, ...($field > 0 ? array_map('intval', $row[$field] ?? []) : [])];
        }

        $want   = array_values(array_filter($want));
        $values = $want === [] ? [] : ModelDoor::shared()->valuesOf($want);
        $out    = [];

        foreach ($pairs as [$field, $url, $title]) {
            foreach ($field > 0 && $url > 0 ? array_map('intval', $row[$field] ?? []) : [] as $record) {
                $address = trim((string) ($values[$record][$url][0] ?? ''));

                if ($address !== '') {
                    $out[] = ['url' => $address, 'title' => (string) ($values[$record][$title][0] ?? '')];
                }
            }
        }

        return $out;
    }

    /**
     * Konzept «Bei Platinen füllt die Fertigung Preis je Stück und Lötdauer vor»: the «Fazit» table gets the manufacturing's facts
     * of the newest revision that was completed (`taxmod_mf_revision_facts`).
     *
     * @param list<\TaxmodDevelopment\Core\Template\Section> $outline
     * @return array<string, array{price: ?float, minutes: ?float}>
     */
    private static function facts(Structure $s, int $project, array $outline): array
    {
        $fazit = array_values(array_filter($outline, static fn ($x): bool => $x->form === 'table' && mb_strtolower(trim($x->heading)) === 'fazit'));

        if ($fazit === [] || ! has_filter('taxmod_mf_revision_facts')) {
            return [];
        }

        $door   = ModelDoor::shared();
        $boards = array_map('intval', ($door->valuesOf([$project])[$project] ?? [])[(int) $s->id('project_boards')] ?? []);
        $revs   = [];

        foreach ($boards === [] ? [] : $door->valuesOf($boards) as $values) {
            array_push($revs, ...array_map('intval', $values[(int) $s->id('board_revisions')] ?? []));
        }

        foreach (array_reverse($revs) as $revision) {
            $fact = apply_filters('taxmod_mf_revision_facts', null, $revision);

            if (is_array($fact) && (($fact['price'] ?? null) !== null || ($fact['minutes'] ?? null) !== null)) {
                return [$fazit[0]->key => ['price' => $fact['price'] ?? null, 'minutes' => $fact['minutes'] ?? null]];
            }
        }

        return [];
    }

    /** @return array<string, string> section key → block markup (the older form, for the editor sidebar) */
    public static function markup(Structure $s, int $project): array
    {
        $data = self::data($s, $project);

        return $data['markup'];
    }

    /**
     * The key of the revisions section while the project has no revision yet (a concept, ISA-WLAN test 30.12.2026): the
     * sections after it are not required then. Empty otherwise.
     */
    public static function openAfter(Structure $s, int $project): string
    {
        $door     = ModelDoor::shared();
        $sections = array_values(array_filter((new ProjectService($s, new ThemeTopicSource($s)))->outline($project)->sections, static fn ($x): bool => $x->form === 'data'));
        $blocks   = array_values(array_filter(array_map(static fn ($x): int => str_starts_with($x->key, 'b') ? (int) substr($x->key, 1) : 0, $sections)));
        $source   = (int) $s->id('dev_block_source');
        $sources  = $blocks === [] ? [] : $door->firstValuesOf($blocks, [$source]);

        foreach ($sections as $section) {
            $block = str_starts_with($section->key, 'b') ? (int) substr($section->key, 1) : 0;

            if ($s->sourceOf(($v = (int) ($sources[$block][$source] ?? 0)) > 0 ? $v : null) === 'revision') {
                $markup = [];

                return self::revisions($s, $project, $markup, static fn (int $id): string => '') === [] ? $section->key : '';
            }
        }

        return '';
    }

    /**
     * The project's revisions, newest first, each with its record block under `revision:<id>`.
     *
     * @param array<string, string> $markup
     * @return list<\TaxmodDevelopment\Core\Template\Revision>
     */
    private static function revisions(Structure $s, int $project, array &$markup, callable $record): array
    {
        $door   = ModelDoor::shared();
        $boards = array_map('intval', ($door->valuesOf([$project])[$project] ?? [])[(int) $s->id('project_boards')] ?? []);
        $revs   = [];

        foreach ($boards === [] ? [] : $door->valuesOf($boards) as $values) {
            array_push($revs, ...array_map('intval', $values[(int) $s->id('board_revisions')] ?? []));
        }

        $revs   = array_reverse($revs);
        $flag   = (int) $s->id('dev_revision_released');
        $label  = (int) $s->id('label');
        $values = $revs === [] ? [] : $door->valuesOf($revs);
        $names  = $revs === [] ? [] : $door->firstValuesOf($revs, [$label]);
        // Stefan 01.01.2027: a revision is named once, with its number — as Fertigung names it (taxmod_mf_revision_names).
        $named  = $revs === [] ? null : apply_filters('taxmod_mf_revision_names', null, $revs);
        $out    = [];

        foreach ($revs as $rev) {
            $markup['revision:' . $rev] = $record($rev);
            $out[] = new \TaxmodDevelopment\Core\Template\Revision($rev, (string) (is_array($named) && isset($named[$rev]) ? $named[$rev] : ($names[$rev][$label] ?? '#' . $rev)), in_array((string) ($values[$rev][$flag][0] ?? ''), ['1', 'true'], true));
        }

        return $out;
    }
}
