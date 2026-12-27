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

    public function render(): string
    {
        $missing = $this->structure->missing();

        if ($missing !== []) {
            return Screen::list(__('Development › Projects', 'taxmod-development'), [[
                'title' => __('Model not ready', 'taxmod-development'),
                'html'  => '<p>' . esc_html__('The model does not name these parts yet:', 'taxmod-development') . ' ' . esc_html(implode(', ', $missing)) . '</p>',
            ]], version: TAXMOD_DEVELOPMENT_VERSION, plugin: 'Taxmod Development');
        }

        $project = absint($_GET['projekt'] ?? 0);

        return $project > 0 ? $this->project($project) : $this->list();
    }

    private function list(): string
    {
        $door     = ModelDoor::shared();
        $node     = (int) $this->structure->id('project');
        $label    = (int) $this->structure->id('label');
        $typeOf   = (int) $this->structure->id('dev_project_type_of');
        $records  = array_map('intval', array_keys($door->records($node)));
        $names    = $door->firstValuesOf($records, [$label, $typeOf]);
        $types    = array_values(array_unique(array_filter(array_map(static fn (array $r): int => (int) ($r[$typeOf] ?? 0), $names))));
        $typeName = $types === [] ? [] : $door->firstValuesOf($types, [(int) $this->structure->id('dev_type_name')]);
        $rows     = [];

        foreach ($records as $record) {
            $type   = (int) ($names[$record][$typeOf] ?? 0);
            $rows[] = [
                '<a href="' . esc_url(self::url(['projekt' => $record])) . '">' . esc_html((string) ($names[$record][$label] ?? '#' . $record)) . '</a>',
                esc_html((string) ($typeName[$type][(int) $this->structure->id('dev_type_name')] ?? '')),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcasecmp(wp_strip_all_tags($a[0]), wp_strip_all_tags($b[0])));

        return Screen::list(__('Development › Projects', 'taxmod-development'), [[
            'title' => sprintf(/* translators: %d: number of projects */ __('Projects (%d)', 'taxmod-development'), count($rows)),
            'html'  => Table::plain([[__('Project', 'taxmod-development')], [__('Project type', 'taxmod-development')]], $rows, __('No projects yet.', 'taxmod-development')),
        ]], version: TAXMOD_DEVELOPMENT_VERSION, plugin: 'Taxmod Development');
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

        foreach ($outline->sections as $section) {
            $text   = $texts[$section->key] ?? null;
            $filled = $section->form === 'data' || ($text !== null && trim($text['text']) !== '');
            $state  = match (true) {
                ! $filled && $section->required => __('missing (required)', 'taxmod-development'),
                ! $filled                       => __('empty (left out)', 'taxmod-development'),
                $text !== null && $text['sum'] !== '' && $text['sum'] !== Checksum::of($text['text']) => __('changed since the post', 'taxmod-development'),
                default                         => __('filled', 'taxmod-development'),
            };
            $rows[] = [esc_html($section->heading), esc_html($section->form), esc_html($section->required ? __('yes', 'taxmod-development') : ''), esc_html($state)];
        }

        $missing = $outline->missing(array_map(static fn (array $t): string => $t['text'], $texts));
        $bar     = Bar::buttons([[
            ListPage::button(__('Edit', 'taxmod-development'), self::url(['projekt' => $project, 'ansicht' => 'bearbeiten']), icon: 'edit'),
            ListPage::button(__('Preview', 'taxmod-development'), add_query_arg(['action' => self::SHOW, 'projekt' => $project, '_wpnonce' => wp_create_nonce(self::SHOW . $project)], admin_url('admin-post.php')), attributes: ['target' => '_blank'], icon: 'visibility'),
            $this->postButton(self::GENERATE, $project, __('Generate post', 'taxmod-development'), 'media-document', $missing === [] ? '' : __('Required sections are empty.', 'taxmod-development')),
            $this->postButton(self::PREVIEW_POST, $project, __('Create preview post', 'taxmod-development'), 'megaphone'),
            $this->postButton(self::SUCCESSOR, $project, __('Create successor project', 'taxmod-development'), 'controls-forward'),
            ...$this->boardButtons($project),
        ]]);
        $details = $edit
            ? (string) apply_filters(\Taxmod\WordPress\Plugin::RECORD_EDITOR_FILTER, '', $project, self::url(['projekt' => $project]), [], [])
            : Table::plain([[__('Section', 'taxmod-development')], [__('Form', 'taxmod-development')], [__('Required', 'taxmod-development')], [__('State', 'taxmod-development')]], $rows, __('The project has no outline yet: choose a project type.', 'taxmod-development'));

        // The revision pages stay in the manufacturing; the project shows its plans and revisions and links there.
        $parts = apply_filters('taxmod_mf_project_parts', null, $project);

        if (is_array($parts) && ! $edit) {
            $links   = array_map(static fn (array $r): array => ['<a href="' . esc_url((string) $r['url']) . '">' . esc_html((string) $r['label']) . '</a>'], (array) ($parts['revisions'] ?? []));
            $details .= Screen::title(__('Build plans and revisions', 'taxmod-development'))
                . Table::plain([[__('Revision', 'taxmod-development')]], $links, __('No build plan yet.', 'taxmod-development'));
            $bar     .= Bar::buttons([[ListPage::button(__('Manufacturing (boxes, orders)', 'taxmod-development'), (string) ($parts['url'] ?? ''), icon: 'hammer')]]);
        }

        return Screen::record(__('Development › Project', 'taxmod-development'), [
            'kind'    => __('Project', 'taxmod-development'),
            'name'    => $name,
            'back'    => self::url(),
            'head'    => ['record' => $project],
            'bar'     => $bar,
            'details' => $details,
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
