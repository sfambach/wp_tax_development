<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Import;

/**
 * B7 «wpls-Quellen in Quellen»: the sources of an old post — the links of its block «Weitere Quellen» (wpls/extra-sources) and
 * every outside link of its text, which the List of Sources lists too. Links to the own site, anchors and mail stay out.
 */
final class SourceLinks
{
    /**
     * @param list<array<string, mixed>> $blocks the post's parsed blocks (parse_blocks)
     * @return array<string, string> address → title, each address once, in the order found
     */
    public static function of(string $content, array $blocks, string $ownHost): array
    {
        $out = [];
        $own = strtolower(preg_replace('/^www\./i', '', $ownHost) ?? $ownHost);

        foreach (self::extra($blocks) as $link) {
            self::add($out, (string) ($link['url'] ?? ''), (string) ($link['title'] ?? ''), $own);
        }

        if (preg_match_all('/<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/isu', $content, $found, PREG_SET_ORDER) !== false) {
            foreach ($found as $a) {
                self::add($out, html_entity_decode($a[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), trim(html_entity_decode(strip_tags($a[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $own);
            }
        }

        return $out;
    }

    /** The same address however it was written: no fragment, no trailing slash, host in lower case. */
    public static function normal(string $url): string
    {
        $url  = trim(preg_replace('/#.*$/', '', trim($url)) ?? $url);
        $host = (string) parse_url($url, PHP_URL_HOST);

        return rtrim($host === '' ? $url : str_replace($host, strtolower($host), $url), '/');
    }

    /** @param array<string, string> $out */
    private static function add(array &$out, string $url, string $title, string $own): void
    {
        $url  = trim($url);
        $host = strtolower(preg_replace('/^www\./i', '', (string) parse_url($url, PHP_URL_HOST)) ?? '');

        if (! preg_match('#^https?://#i', $url) || $host === '' || $host === $own) {
            return;
        }

        $key = self::normal($url);

        if (! isset($out[$key]) || $out[$key] === '') {
            $out[$key] = $title;
        }
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @return list<array<string, mixed>>
     */
    private static function extra(array $blocks): array
    {
        $out = [];

        foreach ($blocks as $block) {
            if (($block['blockName'] ?? '') === 'wpls/extra-sources' && is_array($block['attrs']['links'] ?? null)) {
                array_push($out, ...array_filter($block['attrs']['links'], 'is_array'));
            }

            if (is_array($block['innerBlocks'] ?? null) && $block['innerBlocks'] !== []) {
                array_push($out, ...self::extra($block['innerBlocks']));
            }
        }

        return $out;
    }
}
