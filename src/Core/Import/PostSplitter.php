<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Import;

/**
 * B7: splits an existing post at its H2 headings, so its contents can be taken over into the project once (Stefan 26.12.2026:
 * old posts are not regenerated, but nothing of them may be lost). The post itself stays unchanged.
 */
final class PostSplitter
{
    private const H2 = '/<!-- wp:heading(?:\s+(\{[^}]*\}))?\s*-->\s*<h([1-6])[^>]*>(.*?)<\/h\2>\s*<!-- \/wp:heading -->/su';

    /**
     * @return list<array{heading: string, markup: string, text: string, images: list<int>}> the part before the first H2 as heading ''
     */
    public static function split(string $content): array
    {
        $parts = [];
        $last  = 0;
        $head  = '';

        if (preg_match_all(self::H2, $content, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) !== false) {
            foreach ($found as $match) {
                $attrs = json_decode($match[1][0] ?? '', true);
                $level = is_array($attrs) && isset($attrs['level']) ? (int) $attrs['level'] : (int) $match[2][0];

                if ($level !== 2) {
                    continue;
                }

                $parts[] = self::part($head, substr($content, $last, $match[0][1] - $last));
                $head    = trim(html_entity_decode(strip_tags($match[3][0]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $last    = $match[0][1] + strlen($match[0][0]);
            }
        }

        $parts[] = self::part($head, substr($content, $last));

        return array_values(array_filter($parts, static fn (array $p): bool => $p['heading'] !== '' || trim($p['text']) !== '' || $p['images'] !== []));
    }

    /** @return array{heading: string, markup: string, text: string, images: list<int>} */
    private static function part(string $heading, string $markup): array
    {
        preg_match_all('/<!-- wp:image\s+\{[^}]*"id":(\d+)/', $markup, $ids);
        $text = preg_replace('/<!--.*?-->/s', '', $markup) ?? $markup;
        $text = preg_replace('/<\/(p|li|h[3-6]|tr|figcaption)>/i', "\n\n", $text) ?? $text;
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace("/\n{3,}/", "\n\n", preg_replace("/[ \t]+\n/", "\n", $text) ?? $text) ?? $text);

        return ['heading' => $heading, 'markup' => trim($markup), 'text' => $text, 'images' => array_values(array_map('intval', $ids[1]))];
    }
}
