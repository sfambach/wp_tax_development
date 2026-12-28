<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress\Admin;

use Taxmod\Core\Description\InputKind;
use Taxmod\Core\Listing\ListColumn;
use Taxmod\Core\Tile\Tile;
use Taxmod\Core\Tile\TileTone;
use Taxmod\WordPress\Admin\Bar;
use Taxmod\WordPress\Admin\Link;
use Taxmod\WordPress\Admin\ListPage;
use Taxmod\WordPress\Admin\Table;
use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Structure;
use TaxmodDevelopment\WordPress\DevelopmentRights;

/**
 * «Projekte»: every project in the shared list (Stefan 28.12.2026: one menu point, the standard of every list) — the bar with «+»
 * for a new project, the search, the filter «Projektart», the filter row, «Spalten», the head's sort and grouping, the pages and
 * the row's actions. Under «Fertigung» the manufacturing gives its columns and actions per project ({@see self::html()} `$made`),
 * so nothing of its old list is lost: containers, their content, revisions, open orders, «Neuer Auftrag».
 */
final class ProjectList
{
    public const LIST_ID = 'dev-projects';

    public const SEARCH_FORM = 'taxmod-dev-projects-search';

    public const BULK_FORM = 'taxmod-dev-projects';

    /** The filter «Projektart» in the address: a type's id, or `none` for the projects without one. */
    public const TYPE_ARG = 'art';

    public const CREATE = 'taxmod_dev_create';

    public function __construct(private readonly Structure $structure)
    {
    }

    /**
     * @param array{columns: list<array{key: string, label: string, width: string, number: bool}>, rows: array<int, array{label: string, cells: array<string, string>, texts: array<string, string>, actions: string}>, create: string}|null $made
     *        what the manufacturing shows of each project, or null without it
     * @param array<string, string> $page the query naming the page the list stands on (page, module)
     */
    /**
     * The list's parts for {@see \Taxmod\WordPress\Admin\Screen::list()}: `count` the projects shown, `bar` and `table` escaped HTML.
     *
     * @return array{tiles: list<Tile>, count: int, bar: string, table: string}
     */
    public function parts(?array $made, array $page): array
    {
        $door     = ModelDoor::shared();
        $label    = (int) $this->structure->id('label');
        $typeOf   = (int) $this->structure->id('dev_project_type_of');
        $typeName = (int) $this->structure->id('dev_type_name');
        $records  = array_map('intval', array_keys($door->records((int) $this->structure->id('project'))));
        $values   = $door->firstValuesOf($records, [$label, $typeOf]);
        $types    = $this->types();
        $asked    = sanitize_key((string) ($_GET[self::TYPE_ARG] ?? ''));
        $url      = static fn (array $args = []): string => add_query_arg(array_filter($args + $page + [self::TYPE_ARG => $asked, 's' => sanitize_text_field(wp_unslash((string) ($_GET['s'] ?? '')))], static fn ($v): bool => $v !== ''), admin_url('admin.php'));
        $columns  = [
            new ListColumn('name', __('Project', 'taxmod-development'), fixed: true),
            new ListColumn('type', __('Project type', 'taxmod-development')),
        ];

        foreach ($made['columns'] ?? [] as $column) {
            $columns[] = new ListColumn('mf_' . $column['key'], $column['label'], width: $column['width'], number: $column['number']);
        }

        $view  = ListPage::view(self::LIST_ID, $columns, 'name');
        $rows  = [];
        $tally = array_count_values(array_map(static fn (int $r): int => (int) ($values[$r][$typeOf] ?? 0), $records));

        foreach ($records as $record) {
            $type = (int) ($values[$record][$typeOf] ?? 0);

            if ($asked !== '' && ($asked === 'none' ? $type !== 0 : $type !== (int) $asked)) {
                continue;
            }

            $name  = (string) ($values[$record][$label] ?? $made['rows'][$record]['label'] ?? '#' . $record);
            $kind  = (string) ($types[$type] ?? '');
            $cells = ['name' => $name, 'type' => $kind];
            $shown = ['name' => Link::to(ProjectsPage::url(['projekt' => $record]), $name), 'type' => esc_html($kind === '' ? '—' : $kind)];

            foreach ($made['columns'] ?? [] as $column) {
                $cells['mf_' . $column['key']] = (string) ($made['rows'][$record]['texts'][$column['key']] ?? '');
                $shown['mf_' . $column['key']] = (string) ($made['rows'][$record]['cells'][$column['key']] ?? '—');
            }

            $rows[] = ['id' => $record, 'cells' => $cells, 'shown' => $shown, 'actions' => (string) ($made['rows'][$record]['actions'] ?? '')];
        }

        $paged = ListPage::paged(self::LIST_ID, $view->apply($rows), $url);
        $body  = '';

        foreach ($paged['rows'] as $row) {
            $cells = array_map(static fn (ListColumn $c): string => $row['shown'][$c->key] ?? '', $view->visible());
            // The manufacturing's row brings «Öffnen» to its own project page and «Neuer Auftrag»; the project opens here first.
            $open  = ListPage::openButton(ProjectsPage::url(['projekt' => $row['id']]));
            $body .= ListPage::row(self::BULK_FORM, (string) $row['id'], $cells, trim($open . ' ' . $row['actions']), '', false, array_values($row['cells']));
        }

        if ($body === '') {
            $body = '<tr class="no-items"><td class="colspanchange" colspan="' . esc_attr((string) (count($view->visible()) + 2)) . '">'
                . esc_html($records === [] ? __('No projects yet. «+» creates the first.', 'taxmod-development') : __('No project fits the search or the filter.', 'taxmod-development')) . '</td></tr>';
        }

        $count   = sprintf(/* translators: %d: number of projects */ _n('%d project', '%d projects', $paged['total'], 'taxmod-development'), $paged['total']);
        $filters = ListPage::filters(self::SEARCH_FORM, [[self::TYPE_ARG, ['' => __('All project types', 'taxmod-development'), 'none' => __('Without project type', 'taxmod-development')] + array_map('strval', $types), $asked, __('Project type', 'taxmod-development')]]);
        $search  = ListPage::searchBox(self::SEARCH_FORM, $view->search, __('Project, type, revision …', 'taxmod-development'), $page + array_filter([
            'orderby' => $view->orderBy === 'name' ? '' : $view->orderBy,
            'order'   => $view->descending ? 'desc' : '',
        ]), __('Search', 'taxmod-development'));
        $buttons = $this->createDialog($types) . ($made === null ? '' : (string) $made['create']) . ListPage::filterToggle() . ListPage::columnMenu(self::LIST_ID, $view, $url());

        return [
            'tiles' => $this->tiles($types, $tally, count($records), $url),
            'count' => $paged['total'],
            'bar'   => Bar::list($count, $filters, $search, false, $buttons, $paged['pages']),
            'table' => Table::list(ListPage::heads($view, $url), $body, ListPage::filterRow(self::SEARCH_FORM, $view), $paged['complete'], '10.5em'),
        ];
    }

    /**
     * Stefan 28.12.2026 («bei Development … Kästen oben, das ist ja kein Prozess»): tiles instead of a process bar — «Projekte» (all),
     * one per project type as its filter, «Ohne Projektart» while there are such projects, and «Revisionen».
     *
     * @param array<int, string> $types
     * @param array<int, int>    $tally type id (0 none) → projects
     * @param callable(array<string, string>): string $url
     * @return list<Tile>
     */
    private function tiles(array $types, array $tally, int $all, callable $url): array
    {
        $tile  = static fn (string $label, string $to, int $n): Tile => new Tile($label, $to, (string) $n, [], $n === 0 ? TileTone::Empty : TileTone::Normal);
        $tiles = [$tile(__('Projects', 'taxmod-development'), $url([self::TYPE_ARG => '', 's' => '', 'paged' => '']), $all)];

        foreach ($types as $type => $name) {
            $tiles[] = $tile($name, $url([self::TYPE_ARG => (string) $type, 'paged' => '']), $tally[$type] ?? 0);
        }

        if (($tally[0] ?? 0) > 0) {
            $tiles[] = $tile(__('Without project type', 'taxmod-development'), $url([self::TYPE_ARG => 'none', 'paged' => '']), $tally[0]);
        }

        $revisions = ProjectsPage::revisionsUrl();

        if ($revisions !== '') {
            $tiles[] = new Tile(__('Revisions', 'taxmod-development'), $revisions);
        }

        return $tiles;
    }

    /** The project types by id → name, by name. @return array<int, string> */
    public function types(): array
    {
        $door  = ModelDoor::shared();
        $name  = (int) $this->structure->id('dev_type_name');
        $label = (int) $this->structure->id('label');
        $ids   = array_map('intval', array_keys($door->records((int) $this->structure->id('dev_project_type'))));
        $names = [];

        foreach ($door->firstValuesOf($ids, [$name, $label]) as $id => $row) {
            $names[(int) $id] = (string) ($row[$name] ?? $row[$label] ?? '#' . $id);
        }

        natcasesort($names);

        return $names;
    }

    /** «+ Neues Projekt»: its name and its type, then its page opens to be filled in. @param array<int, string> $types */
    private function createDialog(array $types): string
    {
        if (! current_user_can(DevelopmentRights::DEVELOP)) {
            return '';
        }

        $body = ListPage::form([
            ['label' => __('Name', 'taxmod-development'), 'control' => ListPage::field(InputKind::Line, 'name', '', ['size' => 40, 'required' => true]), 'hint' => __('How the project is called; the post takes its title from it.', 'taxmod-development')],
            ['label' => __('Project type', 'taxmod-development'), 'control' => ListPage::field(InputKind::Choice, 'type', '', ['choices' => ['' => '—'] + array_map('strval', $types)]), 'hint' => __('Decides the outline of the post and the steps of the project.', 'taxmod-development')],
        ]);

        return '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . wp_nonce_field(self::CREATE, '_wpnonce', true, false)
            . '<input type="hidden" name="action" value="' . esc_attr(self::CREATE) . '">'
            . ListPage::dialogAction('taxmod-dev-new', __('New project', 'taxmod-development'), __('Create: project', 'taxmod-development'), $body, 'do', 'create', __('Create', 'taxmod-development'),
                icon: ListPage::ICON_NEW, tooltip: __('New project', 'taxmod-development'), needs: 'name', needsTitle: __('Give the project a name.', 'taxmod-development'))
            . '</form>';
    }
}
