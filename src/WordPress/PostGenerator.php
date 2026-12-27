<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Structure;

/**
 * «Beitrag erzeugen» and the managed «Preview» (§6 of the concept). The post is born a draft from the project's outline and
 * is written into the project's field «Beiträge». The module runs inside WordPress, so it has no connector limit.
 */
final class PostGenerator
{
    /** The category of the short «Preview» posts on fambach.net, offered as a role-free option: other sites set their own. */
    public const PREVIEW_CATEGORY_OPTION = 'taxmod_development_preview_category';

    public function __construct(
        private readonly Structure $structure,
        private readonly ProjectService $projects,
        private readonly ?ModelDoor $door = null,
    ) {
    }

    /**
     * @param array{markup: array<string, string>, revisions: list<\TaxmodDevelopment\Core\Template\Revision>, key: string} $data the blocks the boundary owns
     * @return array{post: int, missing: list<string>, dry_run: bool, content: string}
     */
    public function generate(int $project, string $title, array $data = ['markup' => [], 'revisions' => [], 'key' => ''], bool $dryRun = true): array
    {
        $missing = $this->projects->missing($project);
        $content = $this->projects->markup($project, $data['markup'], $data['revisions'], $data['key'], $data['facts'] ?? []);

        if ($dryRun || $missing !== []) {
            return ['post' => 0, 'missing' => $missing, 'dry_run' => true, 'content' => $content];
        }

        $post = wp_insert_post(['post_title' => $title, 'post_content' => $content, 'post_status' => 'draft', 'post_type' => 'post'], true);

        if (is_wp_error($post)) {
            throw new \RuntimeException($post->get_error_message());
        }

        update_post_meta((int) $post, Hooks::PROJECT_META, $project);
        $this->remember($project, (int) $post);

        return ['post' => (int) $post, 'missing' => [], 'dry_run' => false, 'content' => $content];
    }

    /**
     * The short «Preview» post: title «Preview – <name>», the description as introduction and the featured image.
     * Offered once description and a picture are there (Stefan 26.12.2026); made only on his click.
     */
    public function preview(int $project, string $name, string $description, int $image, bool $dryRun = true): int
    {
        if ($dryRun || trim($description) === '' || $image <= 0) {
            return 0;
        }

        $category = (int) get_option(self::PREVIEW_CATEGORY_OPTION, 0);
        $post     = wp_insert_post([
            'post_title'    => sprintf(/* translators: %s: project name */ __('Preview – %s', 'taxmod-development'), $name),
            'post_content'  => "<!-- wp:paragraph -->\n<p>" . esc_html($description) . "</p>\n<!-- /wp:paragraph -->",
            'post_status'   => 'draft',
            'post_category' => $category > 0 ? [$category] : [],
        ], true);

        if (is_wp_error($post)) {
            throw new \RuntimeException($post->get_error_message());
        }

        set_post_thumbnail((int) $post, $image);
        $this->attach($project, 'dev_project_preview', (int) $post, false);

        return (int) $post;
    }

    /**
     * Once the full post is published, the preview goes to the trash (Stefan 26.12.2026), never deleted: the trash is its way back.
     * Called on `transition_post_status`.
     */
    public function retirePreview(int $project, int $published): bool
    {
        $prev = $this->previewPost($project);

        if ($prev <= 0 || $prev === $published || get_post_status($prev) === 'trash') {
            return false;
        }

        return wp_trash_post($prev) !== false;
    }

    /** «Beiträge» holds media records (address + caption), like the project's links: one more for the new post. */
    private function remember(int $project, int $post): void
    {
        $this->attach($project, 'dev_project_posts', $post, true);
    }

    /** Writes a post as a media record of the project into a field: appended to a list, or as the one value. */
    private function attach(int $project, string $role, int $post, bool $append): void
    {
        $field = $this->structure->id($role);
        $node  = $this->structure->id('dev_medium');
        $url   = $this->structure->id('dev_medium_address');
        $text  = $this->structure->id('dev_medium_caption');

        if ($field === null || $node === null || $url === null || $text === null) {
            return;
        }

        // «Beiträge» and «Preview» are compositions of media records (D-498): a new part for the list, part «0» for the one value.
        $part = [(string) $url => (string) get_permalink($post), (string) $text => get_the_title($post)];
        $held = ($this->door()->valuesOf([$project])[$project] ?? [])[$field] ?? [];
        $key  = $append || $held === [] ? 'post' . $post : '0';

        $this->door()->write([
            ['op' => 'set_values', 'record' => (string) $project, 'values' => [(string) $field => [$key => $part]]],
        ]);
    }

    /** The preview's post id, read from the address of its media record. */
    public function previewPost(int $project): int
    {
        $field = $this->structure->id('dev_project_preview');
        $url   = $this->structure->id('dev_medium_address');
        $row   = $field === null ? [] : ($this->door()->valuesOf([$project])[$project] ?? []);
        $media = (int) ($row[$field][0] ?? 0);
        $addr  = $media > 0 && $url !== null ? (string) ($this->door()->valuesOf([$media])[$media][$url][0] ?? '') : '';

        return $addr === '' ? 0 : url_to_postid($addr);
    }

    private function door(): ModelDoor
    {
        return $this->door ?? ModelDoor::shared();
    }
}
