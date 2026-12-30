<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use TaxmodDevelopment\WordPress\Admin\ProjectActions;

/** B8: a project's outline over MCP, and «Beitrag erzeugen» with a dry run first — the same service as the page's buttons. */
final class DevelopmentAbility
{
    public const PROJECT = 'taxmod-development/project';

    public const GENERATE = 'taxmod-development/generate';

    public const IMPORT = 'taxmod-development/import';

    public const RELEASE = 'taxmod-development/release';

    public function register(): void
    {
        if (! function_exists('wp_register_ability')) {
            return;
        }

        wp_register_ability(self::PROJECT, [
            'label'               => __('Development project', 'taxmod-development'),
            'description'         => 'Reads one development project: its outline (base + project type + topic, in order) with form, required and state per section (filled, empty, missing, changed since the post), and the required sections still empty. Read only.',
            'category'            => 'taxmod',
            'input_schema'        => ['type' => 'object', 'properties' => ['project' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['project'], 'additionalProperties' => false],
            'execute_callback'    => static fn (mixed $input = null): array|\WP_Error => self::guard(static function () use ($input): array {
                $project = (int) (is_array($input) ? ($input['project'] ?? 0) : 0);
                $s       = Plugin::structure();
                $service = new ProjectService($s, new ThemeTopicSource($s));
                $texts   = $service->texts($project);
                $missing = $service->outline($project)->missing(array_map(static fn (array $t): string => $t['text'], $texts), ProjectActions::openAfter($s, $project));
                $absent  = array_map(static fn ($x): string => $x->key, $missing);
                $out     = [];

                foreach ($service->outline($project)->sections as $section) {
                    $text  = trim((string) ($texts[$section->key]['text'] ?? ''));
                    $out[] = ['key' => $section->key, 'heading' => $section->heading, 'level' => $section->level, 'form' => $section->form, 'required' => $section->required,
                        'state' => ! in_array($section->form, \TaxmodDevelopment\Core\Template\Outline::WRITTEN, true) ? 'live' : ($text !== '' ? 'filled' : (in_array($section->key, $absent, true) ? 'missing' : 'empty'))];
                }

                return ['project' => $project, 'title' => ProjectActions::title($s, $project), 'sections' => $out, 'missing' => array_map(static fn ($x): string => $x->heading, $missing), 'topic_readable' => ThemeTopicSource::available()];
            }),
            'permission_callback' => static fn (): bool => current_user_can(DevelopmentRights::DEVELOP),
            'meta'                => ['public' => true, 'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]],
        ]);

        wp_register_ability(self::GENERATE, [
            'label'               => __('Generate a project\'s post', 'taxmod-development'),
            'description'         => 'Builds the post of a development project from its outline. dry_run (default true) answers the title, the required sections still empty and the length of the markup, writes nothing. dry_run=false creates the post as a draft and adds it to the project\'s field «Beiträge»; refused while a required section is empty (sections the generator fills itself never count; without a revision the sections after the revisions are not required yet). «links» are the draft\'s preview and editor, «source_links» the addresses in the sources block. Way back: trash the draft.',
            'category'            => 'taxmod',
            'input_schema'        => ['type' => 'object', 'properties' => ['project' => ['type' => 'integer', 'minimum' => 1], 'dry_run' => ['type' => 'boolean', 'default' => true]], 'required' => ['project'], 'additionalProperties' => false],
            'execute_callback'    => static fn (mixed $input = null): array|\WP_Error => self::guard(static function () use ($input): array {
                $input   = is_array($input) ? $input : [];
                $project = (int) ($input['project'] ?? 0);
                $s       = Plugin::structure();
                $result  = (new PostGenerator($s, new ProjectService($s, new ThemeTopicSource($s))))->generate($project, ProjectActions::title($s, $project), ProjectActions::data($s, $project), ($input['dry_run'] ?? true) !== false);

                // «links» are the draft\'s preview and editor; «source_links» counts the addresses in the sources block (ISA-WLAN 30.12.).
                return ['post' => $result['post'], 'dry_run' => $result['dry_run'], 'missing' => $result['missing'], 'title' => ProjectActions::title($s, $project), 'bytes' => strlen($result['content']),
                    'source_links' => substr_count($result['content'], '{"url":'),
                    'links' => $result['post'] > 0 ? ['preview' => add_query_arg(['p' => $result['post'], 'preview' => 'true'], home_url('/')), 'edit' => admin_url('post.php?post=' . $result['post'] . '&action=edit')] : []];
            }),
            'permission_callback' => static fn (): bool => current_user_can(DevelopmentRights::DEVELOP),
            'meta'                => ['public' => true, 'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => false]],
        ]);

        $this->registerImport();
        $this->registerRelease();
    }

    /** B7, registered from {@see register()}: the takeover of the old posts' contents, report first. */
    private function registerImport(): void
    {
        wp_register_ability(self::IMPORT, [
            'label'               => __('Take over old post contents', 'taxmod-development'),
            'description'         => 'B7 (Stefan 2026-12-26: old posts are not regenerated, but nothing may be lost). Splits each post of the project\'s field «Beiträge» at its H2 headings and maps each part to a building block by name or synonym; what fits none goes to «Sonstiges (übernommen)». dry_run (default true) answers the report per post (heading, block, characters, pictures) and the building blocks that are missing. dry_run=false writes the parts as section texts of the project in one act (only with Stefan\'s card); way back: undo that act. The posts stay unchanged.',
            'category'            => 'taxmod',
            'input_schema'        => ['type' => 'object', 'properties' => ['project' => ['type' => 'integer', 'minimum' => 1], 'dry_run' => ['type' => 'boolean', 'default' => true]], 'required' => ['project'], 'additionalProperties' => false],
            'execute_callback'    => static fn (mixed $input = null): array|\WP_Error => self::guard(static fn (): array => (new ImportService(Plugin::structure()))->run((int) (is_array($input) ? ($input['project'] ?? 0) : 0), ! is_array($input) || ($input['dry_run'] ?? true) !== false)),
            'permission_callback' => static fn (): bool => current_user_can(DevelopmentRights::DEVELOP),
            'meta'                => ['public' => true, 'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => false]],
        ]);
    }

    /** Stefan 26.12.2026: release revisions, and the one-time transition of every revision in use. */
    private function registerRelease(): void
    {
        wp_register_ability(self::RELEASE, [
            'label'               => __('Release revisions', 'taxmod-development'),
            'description'         => 'Sets «Freigegeben» (and its date) at revisions, so new orders and purchases may take them. `revisions` names them; `transition` true takes every revision something already points at (orders, bought boards, purchases) — the one-time step before the release filter counts. dry_run (default true) lists them with label and whether already released. dry_run=false writes one act (Stefan\'s card), and with `transition` turns the switch on; way back: `switch_off` true, then undo that act.',
            'category'            => 'taxmod',
            'input_schema'        => ['type' => 'object', 'properties' => [
                'revisions'  => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1]],
                'transition' => ['type' => 'boolean', 'default' => false],
                'switch_off' => ['type' => 'boolean', 'default' => false],
                'dry_run'    => ['type' => 'boolean', 'default' => true],
            ], 'additionalProperties' => false],
            'execute_callback'    => static fn (mixed $input = null): array|\WP_Error => self::guard(static function () use ($input): array {
                $input   = is_array($input) ? $input : [];
                $service = new ReleaseService(Plugin::structure());

                if (($input['switch_off'] ?? false) === true) {
                    $service->switchOff();

                    return ['revisions' => [], 'act' => 0, 'switch' => false];
                }

                return $service->release(array_map('intval', (array) ($input['revisions'] ?? [])), ($input['transition'] ?? false) === true, ($input['dry_run'] ?? true) !== false);
            }),
            'permission_callback' => static fn (): bool => current_user_can(DevelopmentRights::DEVELOP),
            'meta'                => ['public' => true, 'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true]],
        ]);
    }

    private static function guard(callable $work): array|\WP_Error
    {
        try {
            return $work();
        } catch (\Throwable $e) {
            return new \WP_Error('taxmod_development_refused', $e->getMessage());
        }
    }
}
