<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Template;

/**
 * Builds the block markup of a post from an outline (§6 of the concept). No WordPress: the boundary hands in the
 * texts and the markup of the blocks it owns (data blocks, sources, logbook, gallery).
 *
 * Every section is a group whose `metadata.taxmodDev` remembers the section and the checksum of the text it was made
 * from, so «outdated» can be told later. An empty optional section drops out.
 */
final class Renderer
{
    /**
     * @param array<string, string> $texts   section key → the project's text (forms text, table, list)
     * @param array<string, string> $markup  section key → ready block markup (forms data, gallery, sources, related, log)
     * @param list<Revision>        $revisions newest first; shown in the section `revisions` when the outline has it
     */
    public function render(Outline $outline, array $texts, array $markup = [], array $revisions = [], string $revisionsKey = 'revisions'): string
    {
        $out = [];

        foreach ($outline->sections as $section) {
            $body = $section->key === $revisionsKey && $revisions !== []
                ? $this->revisions($revisions, $markup)
                : $this->body($section, (string) ($texts[$section->key] ?? ''), (string) ($markup[$section->key] ?? ''));

            if ($body === '' && ! $section->required) {
                continue;
            }

            $out[] = $this->group($section, $this->heading($section) . $body, (string) ($texts[$section->key] ?? ''));
        }

        return implode("\n\n", $out);
    }

    private function body(Section $section, string $text, string $markup): string
    {
        return match ($section->form) {
            'text'  => $this->paragraphs($text),
            'table' => $this->table($text),
            'list'  => $this->listBlock($text),
            default => trim($markup) === '' ? '' : trim($markup) . "\n",
        };
    }

    private function heading(Section $section): string
    {
        $level = max(2, min(6, $section->level));
        $attrs = $level === 2 ? '' : ' ' . self::json(['level' => $level]);

        return "<!-- wp:heading{$attrs} -->\n<h{$level} class=\"wp-block-heading\">" . self::e($section->heading) . "</h{$level}>\n<!-- /wp:heading -->\n";
    }

    private function group(Section $section, string $inner, string $text): string
    {
        $attrs = self::json(['metadata' => ['name' => $section->heading, 'taxmodDev' => ['section' => $section->key, 'sum' => Checksum::of($text)]]]);

        return "<!-- wp:group {$attrs} -->\n<div class=\"wp-block-group\">" . $inner . "</div>\n<!-- /wp:group -->";
    }

    private function paragraphs(string $text): string
    {
        $out = '';

        foreach (preg_split('/\R{2,}/u', trim($text)) ?: [] as $chunk) {
            if (trim($chunk) !== '') {
                $out .= "<!-- wp:paragraph -->\n<p>" . nl2br(self::e(trim($chunk)), false) . "</p>\n<!-- /wp:paragraph -->\n";
            }
        }

        return $out;
    }

    /** One line per row, cells split by «|»; the first line is the head. */
    private function table(string $text): string
    {
        $rows = array_values(array_filter(array_map('trim', preg_split('/\R/u', trim($text)) ?: []), static fn (string $r): bool => $r !== ''));

        if ($rows === []) {
            return '';
        }

        $cells = static fn (string $row, string $tag): string => implode('', array_map(static fn (string $c): string => "<{$tag}>" . self::e(trim($c)) . "</{$tag}>", explode('|', $row)));
        $head  = '<thead><tr>' . $cells(array_shift($rows), 'th') . '</tr></thead>';
        $body  = $rows === [] ? '' : '<tbody>' . implode('', array_map(static fn (string $r): string => '<tr>' . $cells($r, 'td') . '</tr>', $rows)) . '</tbody>';

        return "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table>{$head}{$body}</table></figure>\n<!-- /wp:table -->\n"; // G24: post content, a core/table block, not page markup
    }

    private function listBlock(string $text): string
    {
        $items = array_values(array_filter(array_map(static fn (string $l): string => trim(ltrim(trim($l), '-*•')), preg_split('/\R/u', trim($text)) ?: []), static fn (string $l): bool => $l !== ''));

        if ($items === []) {
            return '';
        }

        $inner = implode('', array_map(static fn (string $i): string => "<!-- wp:list-item -->\n<li>" . self::e($i) . "</li>\n<!-- /wp:list-item -->\n", $items));

        return "<!-- wp:list -->\n<ul class=\"wp-block-list\">{$inner}</ul>\n<!-- /wp:list -->\n";
    }

    /**
     * The newest released revision open, every older one folded with its sentence of change (Stefan 26.12.2026).
     *
     * @param list<Revision>        $revisions newest first
     * @param array<string, string> $markup    `revision:<record>` → the revision's data block
     */
    private function revisions(array $revisions, array $markup): string
    {
        $released = array_values(array_filter($revisions, static fn (Revision $r): bool => $r->released));
        $current  = $released[0] ?? null;
        $out      = '';

        if ($current !== null) {
            // The open revision carries its name too: the record block alone says nothing until it is drawn (test 1).
            $out .= "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">" . self::e($current->name) . "</h3>\n<!-- /wp:heading -->\n"
                . trim((string) ($markup['revision:' . $current->record] ?? '')) . "\n";
        }

        foreach ($revisions as $revision) {
            if ($current !== null && $revision->record === $current->record) {
                continue;
            }

            $summary = $revision->name . ($revision->change === '' ? '' : ' – ' . $revision->change);
            $inner   = trim((string) ($markup['revision:' . $revision->record] ?? ''));
            $out    .= "<!-- wp:details -->\n<details class=\"wp-block-details\"><summary>" . self::e($summary) . "</summary>"
                . ($inner === '' ? '' : "\n" . $inner . "\n") . "</details>\n<!-- /wp:details -->\n";
        }

        return $out;
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data): string
    {
        // As WordPress serialises block attributes: no «--» inside a comment.
        return str_replace('--', '\\u002d\\u002d', (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
