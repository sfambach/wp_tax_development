<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Import\HeadingMap;
use TaxmodDevelopment\Core\Import\PostSplitter;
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
     * @return array{project: int, posts: list<array{post: int, title: string, parts: list<array{heading: string, block: string, chars: int, images: int}>}>, missing_blocks: list<string>, act: int}
     */
    public function run(int $project, bool $dryRun = true): array
    {
        $blocks  = $this->blocks();
        $map     = new HeadingMap(array_keys($blocks));
        $report  = [];
        $changes = [];
        $missing = [];

        foreach ($this->posts($project) as $post) {
            $parts = [];

            foreach (PostSplitter::split((string) get_post_field('post_content', $post)) as $i => $part) {
                $block   = $part['heading'] === '' ? $map->blockFor('Einleitung') : $map->blockFor($part['heading']);
                $parts[] = ['heading' => $part['heading'], 'block' => $block, 'chars' => mb_strlen($part['text']), 'images' => count($part['images'])];

                if (! isset($blocks[$block])) {
                    $missing[$block] = true;
                    continue;
                }

                $text = ($part['heading'] !== '' && $block === HeadingMap::LEFTOVER ? $part['heading'] . "\n\n" : '') . $part['text'];
                $ref  = 't' . $post . '_' . $i;
                $changes[] = ['op' => 'create_record', 'ref' => $ref, 'node' => (string) $this->structure->id('dev_section_text'), 'values' => array_filter([
                    (string) $this->structure->id('dev_text_block')    => (string) $blocks[$block],
                    (string) $this->structure->id('dev_text_text')     => $text,
                    (string) $this->structure->id('dev_text_checksum') => Checksum::of($text),
                    (string) $this->structure->id('dev_text_images')   => $part['images'] === [] ? '' : ['values' => array_map('strval', $part['images'])],
                ], static fn ($v): bool => $v !== '')];
            }

            $report[] = ['post' => $post, 'title' => get_the_title($post), 'parts' => $parts];
        }

        $act = 0;

        if (! $dryRun && $changes !== [] && $missing === []) {
            $field = (string) $this->structure->id('dev_project_texts');
            $row   = $this->door()->valuesOf([$project])[$project] ?? [];
            $now   = array_map('strval', $row[(int) $field] ?? []);
            $refs  = array_map(static fn (array $c): string => '@' . $c['ref'], $changes);
            $answer = $this->door()->write([...$changes, ['op' => 'set_values', 'record' => (string) $project, 'values' => [$field => ['values' => [...$now, ...$refs]]]]]);
            $act    = (int) ($answer['act'] ?? 0);
        }

        return ['project' => $project, 'posts' => $report, 'missing_blocks' => array_keys($missing), 'act' => $act];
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
