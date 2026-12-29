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

    /**
     * Addresses shown as a list of links (a manual, drivers): the list of sources finds them in the post.
     *
     * @param list<array{url: string, title: string}> $links
     */
    public static function linkList(array $links): string
    {
        $items = implode('', array_map(static fn (array $l): string => "<!-- wp:list-item -->\n<li><a href=\"" . self::e($l['url']) . '">' . self::e(trim($l['title']) === '' ? $l['url'] : $l['title']) . "</a></li>\n<!-- /wp:list-item -->\n", $links));

        return "<!-- wp:list -->\n<ul class=\"wp-block-list\">{$items}</ul>\n<!-- /wp:list -->\n";
    }

    /**
     * The logbook (Earth 29.12.2026: its text was lost): one row per line of the section text, «Beitrag erstellt» left out because
     * the plugin takes it from the post's history. Rows as wp-changelog keeps them: id, date «TT.MM.JJJJ», comment, author, changedAt.
     *
     * @param list<array{id: string, date: string, comment: string, author: string, changedAt: int}> $rows
     */
    public static function log(array $rows = []): string
    {
        return $rows === [] ? "<!-- wp:wpc/multi-change-note /-->\n" : '<!-- wp:wpc/multi-change-note ' . self::json(['rows' => $rows]) . " /-->\n";
    }

    /**
     * A line «29.12.2026: Text», «29.12.2026 – Text» or just «Text» (then dated `$today`); «- » in front is dropped.
     *
     * @return list<array{id: string, date: string, comment: string, author: string, changedAt: int}>
     */
    public static function logRows(string $text, string $today, string $author, int $now): array
    {
        $rows = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim((string) preg_replace('/^\s*[-*•]\s+/u', '', $line));

            if ($line === '' || preg_match('/^beitrag\s+erstellt\W*$/iu', $line) === 1) {
                continue;
            }

            $date = $today;

            if (preg_match('/^(\d{1,2}\.\d{1,2}\.\d{4})\s*[:\-–]?\s*(.+)$/u', $line, $m) === 1) {
                [$date, $line] = [$m[1], trim($m[2])];
            }

            $rows[] = ['id' => 'row-' . substr(hash('sha256', $date . '|' . $line), 0, 16), 'date' => $date, 'comment' => $line, 'author' => $author, 'changedAt' => $now];
        }

        return $rows;
    }

    /** Other posts of the post's own categories (wp-usefull-blocks, as on fambach.net without pictures). */
    public static function related(): string
    {
        return '<!-- wp:wp-usefull-blocks/ub-related-posts ' . self::json(['showImage' => false]) . " /-->\n";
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
