<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Template;

/**
 * The outline of a post: base + project type + topic, the topic inherited from the root of its tree down to the leaf.
 *
 * A deeper part may add a section or hide an inherited one; it never makes an inherited section optional (§5 of the concept).
 */
final class Outline
{
    /** The forms a person writes; the generator fills the others (gallery, sources, related, log, data) itself. */
    private const WRITTEN = ['text', 'table', 'list'];

    /** @param list<Section> $sections in their order */
    private function __construct(public readonly array $sections)
    {
    }

    /**
     * @param list<list<Section>> $parts base first, then the project type, then the topic from its root to the leaf
     */
    public static function compose(array $parts): self
    {
        /** @var array<string, Section> $byKey */
        $byKey = [];
        $order = [];
        $seq   = 0;

        foreach ($parts as $part) {
            foreach ($part as $section) {
                if (isset($byKey[$section->key])) {
                    $known = $byKey[$section->key];

                    // An inherited section stays as it is; a deeper part may only hide it or make it required.
                    if ($section->hidden) {
                        $byKey[$section->key] = $known->hiddenCopy();
                    } elseif ($section->required && ! $known->required) {
                        $byKey[$section->key] = new Section($known->key, $known->heading, $known->level, $known->form, true, $known->hidden, $known->position, $known->help, $known->preset);
                    }

                    continue;
                }

                $byKey[$section->key] = $section;
                $order[$section->key] = [$section->position, $seq++];
            }
        }

        uksort($order, static fn (string $a, string $b): int => $order[$a] <=> $order[$b]);

        return new self(array_values(array_filter(array_map(static fn (string $key): Section => $byKey[$key], array_keys($order)), static fn (Section $s): bool => ! $s->hidden)));
    }

    /**
     * @param array<string, string> $content   section key → text
     * @param string                $openAfter a section key: the sections after it are not required yet (a board project
     *                                         without a revision is still a concept, ISA-WLAN test 30.12.2026: «Fazit», «Lizenz»)
     * @return list<Section> the required sections without content; a section the generator fills itself (gallery, sources,
     *         related posts, logbook, data) is never missing (ISA-WLAN test 30.12.2026: «Quellen» and «Logbuch» blocked the post)
     */
    public function missing(array $content, string $openAfter = ''): array
    {
        $keys  = array_map(static fn (Section $s): string => $s->key, $this->sections);
        $until = $openAfter === '' ? false : array_search($openAfter, $keys, true);
        $own   = $until === false ? $this->sections : array_slice($this->sections, 0, $until + 1);

        return array_values(array_filter($own, static fn (Section $s): bool => $s->required && in_array($s->form, self::WRITTEN, true) && trim((string) ($content[$s->key] ?? '')) === ''));
    }
}
