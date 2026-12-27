<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Import\HeadingMap;
use TaxmodDevelopment\Core\Import\PostSplitter;
use TaxmodDevelopment\Core\Import\SourceLinks;
use TaxmodDevelopment\Core\Structure;
use TaxmodDevelopment\Core\Template\Checksum;

/**
 * B7: takes the contents of a project's existing posts into its section texts once — a report first (dry run), written only
 * on Stefan's card. The posts stay unchanged; what fits no building block goes to «Sonstiges (übernommen)».
 */
final class ImportService
{
    public function __construct(private readonly Structure $structure, private readonly ?ModelDoor $door = null)
    {
    }

    /**
     * @return array{project: int, posts: list<array{post: int, title: string, parts: list<array{heading: string, block: string, chars: int, images: int}>, sources: int}>, missing_blocks: list<string>, sources: array{new: int, known: int}, act: int}
     */
    public function run(int $project, bool $dryRun = true): array
    {
        $blocks  = $this->blocks();
        $map     = new HeadingMap(array_keys($blocks));
        $report  = [];
        $changes = [];
        $missing = [];
        $links   = [];
        $host    = (string) wp_parse_url(home_url(), PHP_URL_HOST);

        foreach ($this->posts($project) as $post) {
            $parts   = [];
            $content = (string) get_post_field('post_content', $post);
            $found   = SourceLinks::of($content, parse_blocks($content), $host);
            $links  += $found;

            foreach (PostSplitter::split($content) as $i => $part) {
                $block   = $part['heading'] === '' ? $map->blockFor('Einleitung') : $map->blockFor($part['heading']);
                $parts[] = ['heading' => $part['heading'], 'block' => $block, 'chars' => mb_strlen($part['text']), 'images' => count($part['images'])];

                if (! isset($blocks[$block])) {
                    $missing[$block] = true;
                    continue;
                }

                $text = ($part['heading'] !== '' && $block === HeadingMap::LEFTOVER ? $part['heading'] . "\n\n" : '') . $part['text'];
                // «Abschnittstexte» is a composition: each text is a new part of the project (a non-numeric key adds one).
                $changes['t' . $post . '_' . $i] = array_filter([
                    (string) $this->structure->id('dev_text_block')    => (string) $blocks[$block],
                    (string) $this->structure->id('dev_text_text')     => $text,
                    (string) $this->structure->id('dev_text_checksum') => Checksum::of($text),
                    (string) $this->structure->id('dev_text_images')   => $part['images'] === [] ? '' : ['values' => array_map('strval', $part['images'])],
                ], static fn ($v): bool => $v !== '');
            }

            $report[] = ['post' => $post, 'title' => get_the_title($post), 'parts' => $parts, 'sources' => count($found)];
        }

        $act     = 0;
        $row     = $this->door()->valuesOf([$project])[$project] ?? [];
        $sources = $this->sources($links, $row);

        if (! $dryRun && ($changes !== [] || $sources['changes'] !== []) && $missing === []) {
            $values = ($changes === [] ? [] : [(string) $this->structure->id('dev_project_texts') => $changes]) + $sources['values'];
            $answer = $this->door()->write([...$sources['changes'], ['op' => 'set_values', 'record' => (string) $project, 'values' => $values]]);
            $act    = (int) ($answer['act'] ?? 0);
        }

        return ['project' => $project, 'posts' => $report, 'missing_blocks' => array_keys($missing), 'sources' => ['new' => $sources['new'], 'known' => $sources['known']], 'act' => $act];
    }

    /**
     * B7 «wpls-Quellen in Quellen»: each address once in the shared «Quellenverzeichnis» — an entry that has it already is taken,
     * any other is made — and all of them in the project's «Quellen», after those it holds.
     *
     * @param array<string, string>    $links address → title
     * @param array<int, list<string>> $row   the project's values
     * @return array{changes: list<array<string, mixed>>, values: array<string, mixed>, new: int, known: int}
     */
    private function sources(array $links, array $row): array
    {
        $node  = $this->structure->id('source_entry');
        $site  = $this->structure->id('source_website');
        $field = $this->structure->id('project_sources');
        $note  = $this->structure->id('source_note');

        if ($links === [] || $node === null || $site === null || $field === null) {
            return ['changes' => [], 'values' => [], 'new' => 0, 'known' => 0];
        }

        $have = [];

        foreach ($this->door()->records($node) as $record => $values) {
            foreach ($values[$site] ?? [] as $url) {
                $have[SourceLinks::normal((string) $url)] ??= (int) $record;
            }
        }

        $held    = array_map('strval', $row[$field] ?? []);
        $list    = $held;
        $changes = [];
        $known   = 0;
        $i       = 0;

        foreach (array_keys($links) as $url) {
            if (isset($have[$url])) {
                $known++;
                $id = (string) $have[$url];
            } else {
                $ref       = 'q' . $i++;
                // The link's words go into «Hinweis», so the entry keeps what the post called it.
                $changes[] = ['op' => 'create_record', 'ref' => $ref, 'node' => (string) $node, 'values' => array_filter([(string) $site => $url,
                    (string) ($note ?? '') => trim((string) $links[$url])], static fn (string $v, string $k): bool => $k !== '' && $v !== '', ARRAY_FILTER_USE_BOTH)];
                $id        = '@' . $ref;
            }

            if (! in_array($id, $list, true)) {
                $list[] = $id;
            }
        }

        return ['changes' => $changes, 'values' => $list === $held ? [] : [(string) $field => ['values' => $list]], 'new' => count($changes), 'known' => $known];
    }

    /** @return list<int> the project's posts, from the addresses of its «Beiträge» */
    private function posts(int $project): array
    {
        $field = $this->structure->id('dev_project_posts');
        $url   = $this->structure->id('dev_medium_address');
        $row   = $field === null ? [] : ($this->door()->valuesOf([$project])[$project] ?? []);
        $media = array_map('intval', $row[$field] ?? []);
        $out   = [];

        foreach ($media === [] || $url === null ? [] : $this->door()->valuesOf($media) as $values) {
            $post = url_to_postid((string) ($values[$url][0] ?? ''));

            if ($post > 0) {
                $out[$post] = $post;
            }
        }

        return array_values($out);
    }

    /** @return array<string, int> block name → record */
    private function blocks(): array
    {
        $node = (int) $this->structure->id('dev_building_block');
        $name = (int) $this->structure->id('dev_block_name');
        $out  = [];

        foreach ($this->door()->records($node) as $record => $values) {
            $label = trim((string) ($values[$name][0] ?? ''));

            if ($label !== '') {
                $out[$label] = (int) $record;
            }
        }

        return $out;
    }

    private function door(): ModelDoor
    {
        return $this->door ?? ModelDoor::shared();
    }
}
