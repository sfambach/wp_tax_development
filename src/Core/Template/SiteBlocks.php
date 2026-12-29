<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Template;

/**
 * The blocks of a post that come from the site, not from a section text (Sonoff test 29.12.2026): pictures with alt text and
 * caption, the gallery, the list of sources with «Weitere Quellen», the logbook and the AI note. The boundary hands in what
 * WordPress knows of an attachment; nothing here reads WordPress.
 */
final class SiteBlocks
{
    /** @param array{id: int, url: string, alt: string, caption: string} $image */
    public static function image(array $image): string
    {
        $id      = (int) $image['id'];
        $caption = trim($image['caption']) === '' ? '' : '<figcaption class="wp-element-caption">' . self::e($image['caption']) . '</figcaption>';

        return '<!-- wp:image ' . self::json(['id' => $id, 'sizeSlug' => 'large', 'linkDestination' => 'none']) . " -->\n"
            . '<figure class="wp-block-image size-large"><img src="' . self::e($image['url']) . '" alt="' . self::e($image['alt']) . '" class="wp-image-' . $id . '"/>'
            . $caption . "</figure>\n<!-- /wp:image -->\n";
    }

    /** @param list<array{id: int, url: string, alt: string, caption: string}> $images */
    public static function images(array $images): string
    {
        return implode('', array_map(self::image(...), $images));
    }

    /** @param list<array{id: int, url: string, alt: string, caption: string}> $images */
    public static function gallery(array $images): string
    {
        if ($images === []) {
            return '';
        }

        return '<!-- wp:gallery ' . self::json(['linkTo' => 'none']) . " -->\n"
            . '<figure class="wp-block-gallery has-nested-images columns-default is-cropped">' . self::images($images) . "</figure>\n<!-- /wp:gallery -->\n";
    }

    /**
     * The sources as on fambach.net (Beitrag 15919): the list of the links in the text, then «Weitere Quellen» for the project's
     * links the text does not name — invisible in the post, listed with the others.
     *
     * @param list<array{url: string, title: string}> $extra
     */
    public static function sources(array $extra): string
    {
        $out = '<!-- wp:wpls/sources-table ' . self::json(['displayFormat' => 'list']) . " /-->\n";

        return $extra === [] ? $out : $out . '<!-- wp:wpls/extra-sources ' . self::json(['links' => array_map(static fn (array $l): array => ['url' => $l['url'], 'title' => $l['title']], $extra)]) . " /-->\n";
    }

    /** The logbook, empty: the plugin takes «Beitrag erstellt» from the post's history. */
    public static function log(): string
    {
        return "<!-- wp:wpc/multi-change-note /-->\n";
    }

    /** A reusable block, such as the AI note before the sources. */
    public static function reusable(int $ref): string
    {
        return $ref > 0 ? '<!-- wp:block ' . self::json(['ref' => $ref]) . " /-->\n" : '';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data): string
    {
        return str_replace('--', '\\u002d\\u002d', (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
