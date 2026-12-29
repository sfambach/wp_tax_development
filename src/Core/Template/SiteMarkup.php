<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Template;

/**
 * The markup of the sections that are no text (Sonoff test 29.12.2026: gallery, pictures, sources, logbook and AI note were
 * missing from the post): per section key, plus `images:<key>` for the pictures of a section text and `before:<key>` for the
 * AI note ahead of the sources. Data sections stay with the boundary; nothing here reads WordPress.
 */
final class SiteMarkup
{
    /**
     * @param list<Section>                                                     $sections
     * @param array<string, array{text: string, images: list<int>}>            $texts    section key → text and its pictures
     * @param list<int>                                                         $projectImages the project's «Bilder» without the featured image, the gallery without pictures of its own
     * @param array<int, array{id: int, url: string, alt: string, caption: string}> $pictures attachment id → what WordPress knows
     * @param list<array{url: string, title: string}>                           $links    the project's links and sources
     * @param int                                                               $featured the post's featured image, left out of the gallery
     * @param list<int>                                                         $materialImages a board project's finished, then bare board pictures: the gallery
     * @param string                                                            $today    «TT.MM.JJJJ» for log lines without a date of their own
     * @return array<string, string>
     */
    public static function build(array $sections, array $texts, array $projectImages, array $pictures, array $links, int $aiNote = 0, string $today = '', string $author = '', int $now = 0, int $featured = 0, array $materialImages = []): array
    {
        $out  = [];
        // The list of sources is the last section of form «sources» (the base's «Quellen»); others, like a topic's «Handbuch», list links.
        $main = array_values(array_filter($sections, static fn (Section $x): bool => $x->form === 'sources'));
        $main = $main === [] ? '' : end($main)->key;
        $pick = static fn (array $ids): array => array_values(array_filter(array_map(static fn (int $id): ?array => $pictures[$id] ?? null, $ids)));

        foreach ($sections as $section) {
            $own = $texts[$section->key]['images'] ?? [];

            switch ($section->form) {
                case 'gallery':
                    $base               = $materialImages !== [] ? $materialImages : ($own !== [] ? $own : $projectImages);
                    $out[$section->key] = SiteBlocks::gallery($pick(array_values(array_diff($base, [$featured]))));
                    break;
                case 'related':
                    $out[$section->key] = SiteBlocks::related();
                    break;
                case 'sources':
                    // The section's own text is a list of addresses (Sonoff 29.12.): invisible under «Weitere Quellen», not a second list.
                    $list   = (string) ($texts[$section->key]['text'] ?? '');
                    $others = array_diff_key($texts, [$section->key => true]);

                    if ($section->key === $main) {
                        $out[$section->key]             = SiteBlocks::sources(self::unnamed([...$links, ...self::addresses($list)], $others));
                        $out['before:' . $section->key] = SiteBlocks::reusable($aiNote);
                    } elseif (self::addresses($list) !== []) {
                        // A further list such as «Handbuch» (Earth 29.12.): its addresses as a list, no second list of sources or AI note.
                        $out[$section->key] = SiteBlocks::linkList(self::addresses($list));
                    }
                    break;
                case 'log':
                    $out[$section->key] = SiteBlocks::log(SiteBlocks::logRows((string) ($texts[$section->key]['text'] ?? ''), $today, $author, $now));
                    break;
                default:
                    if ($own !== []) {
                        $out['images:' . $section->key] = SiteBlocks::images($pick($own));
                    }
            }
        }

        return array_filter($out, static fn (string $m): bool => $m !== '');
    }

    /**
     * The http(s) addresses of a text, each with the rest of its line as title when there is one («Titel: https://…»).
     *
     * @return list<array{url: string, title: string}>
     */
    public static function addresses(string $text): array
    {
        $out = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            if (preg_match('/https?:\/\/[^\s<>»"]*[^\s<>»".,;:!?)]/u', $line, $m) === 1) {
                $title = trim(str_replace($m[0], '', $line), " \t-–:·|");
                $out[] = ['url' => $m[0], 'title' => $title];
            }
        }

        return $out;
    }

    /**
     * The links no section text names: they go to «Weitere Quellen»; the named ones the list of sources finds in the text.
     *
     * @param list<array{url: string, title: string}>                $links
     * @param array<string, array{text: string, images: list<int>}> $texts
     * @return list<array{url: string, title: string}>
     */
    public static function unnamed(array $links, array $texts): array
    {
        $all  = implode("\n", array_map(static fn (array $t): string => $t['text'], $texts));
        $seen = [];
        $out  = [];

        foreach ($links as $link) {
            $url = trim($link['url']);

            if ($url === '' || isset($seen[$url]) || str_contains($all, $url)) {
                continue;
            }

            $seen[$url] = true;
            $out[]      = ['url' => $url, 'title' => trim($link['title']) === '' ? $url : trim($link['title'])];
        }

        return $out;
    }
}
