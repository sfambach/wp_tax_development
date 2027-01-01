<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress\Admin;

use Taxmod\WordPress\Admin\Bar;
use Taxmod\WordPress\Admin\ListPage;
use Taxmod\WordPress\Admin\Screen;
use Taxmod\WordPress\Admin\Table;
use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Structure;
use TaxmodDevelopment\Core\Template\Checksum;
use TaxmodDevelopment\WordPress\DevelopmentRights;
use TaxmodDevelopment\WordPress\Plugin;
use TaxmodDevelopment\WordPress\ProjectService;
use TaxmodDevelopment\WordPress\ThemeTopicSource;

/**
 * «Entwicklung › Projekte»: the list of projects, and one project with its outline, its state per section and the steps
 * «Vorschau», «Beitrag erzeugen» and «Preview anlegen». Editing goes through the modeller's record editor (D-1025).
 */
final class ProjectsPage
{
    public const GENERATE = 'taxmod_dev_generate';

    public const PREVIEW_POST = 'taxmod_dev_preview_post';

    public const SHOW = 'taxmod_dev_show';

    public const SUCCESSOR = 'taxmod_dev_successor';
    public const TO_BOARD = 'taxmod_dev_to_board';
    public const TO_BOARD_UNDO = 'taxmod_dev_to_board_undo';

    public function __construct(private readonly Structure $structure)
    {
    }

    public static function url(array $args = []): string
    {
        return add_query_arg(['page' => 'taxmod-lager-modul', 'module' => Plugin::PAGE] + $args, admin_url('admin.php'));
    }

    /**
     * Stefan 28.12.2026 (projects belong to «Entwicklung»): what the manufacturing shows of projects — containers, their content,
     * revisions, open orders, «Neuer Auftrag» — asked once (`taxmod_mf_projects_parts`, Fertigung ≥ the release that has it); null
     * without it.
     *
     * @param list<int> $projects
     * @return array<string, mixed>|null
     */
    public static function made(array $projects = []): ?array
    {
        $made = apply_filters('taxmod_mf_projects_parts', null, $projects);

        return is_array($made) && isset($made['columns'], $made['rows']) ? $made : null;
    }

    /**
     * The list of revisions — the manufacturing's «Revisionen» until it moves under «Entwicklung» (`taxmod_dev_revisions_url` lets
     * its new place answer); '' without it.
     */
    public static function revisionsUrl(): string
    {
        $given = apply_filters('taxmod_dev_revisions_url', '');

        if (is_string($given) && $given !== '') {
            return $given;
        }

        $views = \TaxmodManufacturing\WordPress\Admin\OrdersPage::class . '::VIEWS';

        return class_exists(\TaxmodManufacturing\WordPress\Admin\OrdersPage::class) && defined($views) && isset(constant($views)['revisions'])
            ? add_query_arg(['page' => 'taxmod-lager-modul', 'module' => (string) constant($views)['revisions']], admin_url('admin.php'))
            : '';
    }

    public function render(): string
    {
        $missing = $this->structure->missing();

        if ($missing !== []) {
            return Screen::list(__('Projects', 'taxmod-development'), [[
                'title' => __('Model not ready', 'taxmod-development'),
                'html'  => '<p>' . esc_html__('The model does not name these parts yet:', 'taxmod-development') . ' ' . esc_html(implode(', ', $missing)) . '</p>',
            ]], version: TAXMOD_DEVELOPMENT_VERSION, plugin: 'Taxmod Development');
        }

        $project = absint($_GET['projekt'] ?? 0);

        return $project > 0 ? $this->project($project) : $this->list();
    }

    private function list(): string
    {
        $list = (new ProjectList($this->structure))->parts(self::made(), ['page' => 'taxmod-lager-modul', 'module' => Plugin::PAGE]);

        $tiles = $list['tiles'];
        unset($list['tiles']);

        return Screen::list(__('Projects', 'taxmod-development'), [['kinds' => __('Projects', 'taxmod-development')] + $list], version: TAXMOD_DEVELOPMENT_VERSION, plugin: 'Taxmod Development', tiles: $tiles);
    }

    private function project(int $project): string
    {
        $service = new ProjectService($this->structure, new ThemeTopicSource($this->structure));
        $outline = $service->outline($project);
        $texts   = $service->texts($project);
        $label   = (int) $this->structure->id('label');
        $name    = (string) (ModelDoor::shared()->firstValuesOf([$project], [$label])[$project][$label] ?? '#' . $project);
        $edit    = ($_GET['ansicht'] ?? '') === 'bearbeiten' && current_user_can(DevelopmentRights::DEVELOP);
        $rows    = [];
        // One rule for the column, the button and the generator (Earth r73 30.12.2026): Outline::missing() with the concept phase.
        $missing = $outline->missing(array_map(static fn (array $t): string => $t['text'], $texts), ProjectActions::openAfter($this->structure, $project));
        $absent  = array_map(static fn ($s): string => $s->key, $missing);

        foreach ($outline->sections as $section) {
            $text   = $texts[$section->key] ?? null;
            $filled = ! in_array($section->form, \TaxmodDevelopment\Core\Template\Outline::WRITTEN, true) || ($text !== null && trim($text['text']) !== '');
            $state  = match (true) {
                in_array($section->key, $absent, true) => __('missing (required)', 'taxmod-development'),
                ! $filled                       => __('empty (left out)', 'taxmod-development'),
                $text !== null && $text['sum'] !== '' && $text['sum'] !== Checksum::of($text['text']) => __('changed since the post', 'taxmod-development'),
                default                         => __('filled', 'taxmod-development'),
            };
            $rows[] = [esc_html($section->heading), esc_html($section->form), esc_html($section->required ? __('yes', 'taxmod-development') : ''), esc_html($state)];
        }

        // The manufacturing's part of the project: its page (boxes, orders) and its revisions; the revision pages stay there.
        $parts   = apply_filters('taxmod_mf_project_parts', null, $project);
        // Stefan 28.12.2026 («im Projekt selbst sagen, das möchte ich jetzt fertigen»): «Fertigen» chooses the revision in the
        // manufacturing's own dialog of a new order — one toolbar with the project's other steps.
        $made    = $edit ? [] : (array) (self::made([$project])['rows'][$project] ?? []);
        $build   = (string) ($made['build'] ?? '');
        $bar     = Bar::buttons([[
            ListPage::button(__('Edit', 'taxmod-development'), self::url(['projekt' => $project, 'ansicht' => 'bearbeiten']), icon: 'edit'),
            ListPage::button(__('Preview', 'taxmod-development'), add_query_arg(['action' => self::SHOW, 'projekt' => $project, '_wpnonce' => wp_create_nonce(self::SHOW . $project)], admin_url('admin-post.php')), attributes: ['target' => '_blank'], icon: 'visibility'),
            $this->postButton(self::GENERATE, $project, __('Generate post', 'taxmod-development'), 'media-document', $missing === [] ? '' : sprintf(/* translators: %s: section headings */ __('Required sections are empty: %s', 'taxmod-development'), implode(', ', array_map(static fn ($s): string => $s->heading, $missing)))),
            $this->postButton(self::PREVIEW_POST, $project, __('Create preview post', 'taxmod-development'), 'megaphone'),
            $this->postButton(self::SUCCESSOR, $project, __('Create successor project', 'taxmod-development'), 'controls-forward'),
            ...$this->boardButtons($project),
            $build,
            ...array_map('strval', (array) ($made['jumps'] ?? [])),
            // Without the manufacturing's sections here, its own project page still holds boxes and orders.
            is_array($parts) && ! $edit && ! isset($made['sections']) ? ListPage::button(__('Manufacturing (boxes, orders)', 'taxmod-development'), (string) ($parts['url'] ?? ''), icon: 'hammer') : '',
        ]]);
        $details = $edit
            ? (string) apply_filters(\Taxmod\WordPress\Plugin::RECORD_EDITOR_FILTER, '', $project, self::url(['projekt' => $project]), [], [])
            : Table::plain([[__('Section', 'taxmod-development')], [__('Form', 'taxmod-development')], [__('Required', 'taxmod-development')], [__('State', 'taxmod-development')]], $rows, __('The project has no outline yet: choose a project type.', 'taxmod-development'));

        if (is_array($parts) && ! $edit && ! isset($made['sections'])) {
            $links   = array_map(static fn (array $r): array => ['<a href="' . esc_url((string) $r['url']) . '">' . esc_html((string) $r['label']) . '</a>'], (array) ($parts['revisions'] ?? []));
            $details .= Screen::title(__('Build plans and revisions', 'taxmod-development'))
                . Table::plain([[__('Revision', 'taxmod-development')]], $links, __('No build plan yet.', 'taxmod-development'));
        }

        return Screen::record(__('Project', 'taxmod-development'), [
            'kind'    => __('Project', 'taxmod-development'),
            'name'    => $name,
            // Stefan 01.01.2027 «bei Bearbeiten … kommt er in die Gesamtübersicht, anstatt in das bearbeitete Projekt»: from the edit
            // view the way back is the project, only from the project itself the overview.
            'back'      => $edit ? self::url(['projekt' => $project]) : self::url(),
            'backLabel' => $edit ? __('To the project', 'taxmod-development') : '',
            'head'    => ['record' => $project],
            'bar'     => $bar,
            'details' => $details,
            // One project page (Stefan 28.12.2026): revisions, open orders and project boxes from the manufacturing.
            'sections' => array_values(array_filter((array) ($made['sections'] ?? []), 'is_array')),
        ], TAXMOD_DEVELOPMENT_VERSION, 'Taxmod Development');
    }

    private function postButton(string $action, int $project, string $label, string $icon, string $blocked = ''): string
    {
        if ($blocked !== '') {
            return ListPage::button($label, attributes: ['disabled' => 'disabled', 'title' => $blocked, 'type' => 'button'], icon: $icon);
        }

        return ListPage::button($label, add_query_arg(['action' => $action, 'projekt' => $project, '_wpnonce' => wp_create_nonce($action . $project)], admin_url('admin-post.php')), icon: $icon);
    }

    /**
     * «In Platine überführen» while the project has parts and no plan; its way back while the conversion may be undone.
     *
     * @return list<string>
     */
    private function boardButtons(int $project): array
    {
        $board = new \TaxmodDevelopment\WordPress\BoardConversionService(Plugin::structure());

        if ($board->actOf($project) > 0) {
            return [$this->postButton(self::TO_BOARD_UNDO, $project, __('Take back the conversion to a board', 'taxmod-development'), ListPage::ICON_UNDO)];
        }

        return $board->possible($project) ? [$this->postButton(self::TO_BOARD, $project, __('Turn into a board', 'taxmod-development'), 'admin-generic')] : [];
    }
}
