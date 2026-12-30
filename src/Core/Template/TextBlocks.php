<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Template;

/**
 * A section text as blocks (Sonoff test 29.12.2026: lists, a table and code ran together in paragraphs). The text is plain text
 * with a few line rules, each chunk between blank lines read on its own:
 *
 * - a chunk fenced by ``` is a code block, kept as typed;
 * - every line «- », «* » or «• » is a list;
 * - a chunk that starts «1. » is one step of a numbered list, the following numbered chunks joining it;
 * - two or more lines that all carry «|» are a table, the first line its head («|---|» lines left out);
 * - a line «### Titel» (or «####») is a sub-heading of the section, level 3 (4) (ISA-WLAN test 30.12.2026);
 * - anything else is a paragraph, its single line breaks kept.
 *
 * Everything is escaped: the text is never markup. Outside code, «[Titel](https://…)» and a bare https address become links,
 * so that the list of sources finds them.
 */
final class TextBlocks
{
    public static function of(string $text): string
    {
        $out   = '';
        $steps = [];
        $start = 1;

        foreach (self::chunks($text) as [$kind, $chunk]) {
            if ($kind === 'step') {
                $start  = $steps === [] ? (int) $chunk[0] : $start;
                $steps[] = $chunk[1];

                continue;
            }

            $out  .= self::steps($steps, $start);
            $steps = [];
            $out  .= match ($kind) {
                'code'    => self::code($chunk[0]),
                'list'    => self::listBlock($chunk),
                'table'   => self::table($chunk),
                'heading' => self::heading((int) $chunk[0], $chunk[1]),
                default   => self::paragraph($chunk[0]),
            };
        }

        return $out . self::steps($steps, $start);
    }

    /** @return list<array{0: string, 1: list<string>}> kind and its lines (a step: number, text) */
    private static function chunks(string $text): array
    {
        $out   = [];
        $parts = preg_split('/^```[^\n]*\n(.*?)^```[ \t]*$/msu', str_replace(["\r\n", "\r"], "\n", trim($text)), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                $out[] = ['code', [rtrim($part, "\n")]];

                continue;
            }

            // A «###» line ends the chunk above it and starts its own, also without a blank line (code is split off before).
            $part = (string) preg_replace('/^[ \t]*(#{3,4}[ \t]+\S.*)$/mu', "\n\$1\n", $part);

            foreach (preg_split('/\n[ \t]*\n/u', trim($part)) ?: [] as $chunk) {
                $chunk = trim($chunk, "\n");

                if (trim($chunk) === '') {
                    continue;
                }

                $lines = explode("\n", $chunk);

                // A sub-heading is the chunk's first line; the rest of the chunk is read on its own.
                if (preg_match('/^(#{3,4})\s+(\S.*)$/u', trim($lines[0]), $h) === 1) {
                    $out[] = ['heading', [(string) strlen($h[1]), trim($h[2])]];
                    array_shift($lines);
                    $chunk = trim(implode("\n", $lines), "\n");

                    if (trim($chunk) === '') {
                        continue;
                    }

                    $lines = explode("\n", $chunk);
                }

                foreach (self::runs($lines) as $run) {
                    array_push($out, ...self::kind($run));
                }
            }
        }

        return $out;
    }

    /**
     * A chunk split where list lines, table lines («|») and other lines meet (ISA-WLAN 30.12.2026: «Text:» right above
     * «- **a** …» or a table made the whole chunk one paragraph); an indented line after a list item belongs to it.
     *
     * @param list<string> $lines
     * @return list<list<string>>
     */
    private static function runs(array $lines): array
    {
        $runs = [];
        $was  = '';

        foreach ($lines as $line) {
            if ($was === 'list' && preg_match('/^[ \t]+[^\s\-*•]/u', $line) === 1) {
                $last = count($runs) - 1;
                $runs[$last][count($runs[$last]) - 1] .= ' ' . trim($line);

                continue;
            }

            $kind = match (true) {
                preg_match('/^\s*[-*•]\s+\S/u', $line) === 1 => 'list',
                str_contains($line, '|')                     => 'table',
                default                                      => 'text',
            };

            if ($kind !== $was) {
                $runs[] = [];
            }

            $runs[count($runs) - 1][] = $line;
            $was = $kind;
        }

        return $runs;
    }

    /**
     * @param list<string> $lines one run of a chunk
     * @return list<array{0: string, 1: list<string>}>
     */
    private static function kind(array $lines): array
    {
        $chunk = implode("\n", $lines);

        if (array_filter($lines, static fn (string $l): bool => preg_match('/^\s*[-*•]\s+\S/u', $l) !== 1) === []) {
            return [['list', array_map(static fn (string $l): string => trim((string) preg_replace('/^\s*[-*•]\s+/u', '', $l)), $lines)]];
        }

        if (preg_match('/^\s*(\d+)[.)]\s+(.*)$/su', $chunk, $m) === 1) {
            return [['step', [$m[1], $m[2]]]];
        }

        if (count($lines) >= 2 && array_filter($lines, static fn (string $l): bool => ! str_contains($l, '|')) === []) {
            return [['table', $lines]];
        }

        return [['paragraph', [$chunk]]];
    }

    private static function paragraph(string $text): string
    {
        return "<!-- wp:paragraph -->\n<p>" . self::lines($text) . "</p>\n<!-- /wp:paragraph -->\n";
    }

    private static function heading(int $level, string $text): string
    {
        return '<!-- wp:heading ' . json_encode(['level' => $level]) . " -->\n<h{$level} class=\"wp-block-heading\">" . self::e($text) . "</h{$level}>\n<!-- /wp:heading -->\n";
    }

    private static function code(string $code): string
    {
        return "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>" . self::e($code) . "</code></pre>\n<!-- /wp:code -->\n";
    }

    /** @param list<string> $items */
    private static function listBlock(array $items, bool $ordered = false, int $start = 1): string
    {
        $inner = implode('', array_map(static fn (string $i): string => "<!-- wp:list-item -->\n<li>" . self::lines(trim($i)) . "</li>\n<!-- /wp:list-item -->\n", $items));
        $attrs = $ordered ? ' ' . json_encode(['ordered' => true] + ($start > 1 ? ['start' => $start] : [])) : '';
        $tag   = $ordered ? 'ol' : 'ul';
        $open  = $ordered && $start > 1 ? "<ol class=\"wp-block-list\" start=\"{$start}\">" : "<{$tag} class=\"wp-block-list\">";

        return "<!-- wp:list{$attrs} -->\n{$open}{$inner}</{$tag}>\n<!-- /wp:list -->\n";
    }

    /** @param list<string> $steps */
    private static function steps(array $steps, int $start): string
    {
        return $steps === [] ? '' : self::listBlock($steps, true, $start);
    }

    /** @param list<string> $lines */
    public static function table(array $lines): string
    {
        $rows = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || preg_match('/^\|?[\s:|-]+\|?$/u', $line) === 1) {
                continue;
            }

            $rows[] = array_map('trim', explode('|', trim($line, '|')));
        }

        if ($rows === []) {
            return '';
        }

        $cells = static fn (array $row, string $tag): string => implode('', array_map(static fn (string $c): string => "<{$tag}>" . self::strong(self::links(self::e($c))) . "</{$tag}>", $row));
        $head  = '<thead><tr>' . $cells(array_shift($rows), 'th') . '</tr></thead>';
        $body  = $rows === [] ? '' : '<tbody>' . implode('', array_map(static fn (array $r): string => '<tr>' . $cells($r, 'td') . '</tr>', $rows)) . '</tbody>';

        return "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table>{$head}{$body}</table></figure>\n<!-- /wp:table -->\n"; // G24: post content, a core/table block, not page markup
    }

    private static function lines(string $text): string
    {
        return nl2br(self::strong(self::links(self::e($text))), false);
    }

    /** On escaped text: «[Titel](url)» and bare http(s) addresses as links; a trailing «.», «,», «)» stays outside. */
    private static function links(string $escaped): string
    {
        $done = preg_replace_callback('/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/u', static fn (array $m): string => '<a href="' . $m[2] . '">' . $m[1] . '</a>', $escaped) ?? $escaped;

        return preg_replace_callback('/(?<!href=")(?<![">])\bhttps?:\/\/[^\s<]*[^\s<.,;:!?)]/u', static fn (array $m): string => '<a href="' . $m[0] . '">' . $m[0] . '</a>', $done) ?? $done;
    }

    /** On escaped text: «**fett**» as strong (ISA-WLAN 30.12.2026). */
    private static function strong(string $escaped): string
    {
        return preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
