<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Template;

/**
 * The outline of a post: base + project type + topic, the topic inherited from the root of its tree down to the leaf.
 *
 * A deeper part may add a section or hide an inherited one; it never makes an inherited section optional (§5 of the concept).
 */
final class Outline
{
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
     * @param array<string, string> $content section key → text
     * @return list<Section> the required sections without content
     */
    public function missing(array $content): array
    {
        return array_values(array_filter($this->sections, static fn (Section $s): bool => $s->required && $s->form !== 'data' && trim((string) ($content[$s->key] ?? '')) === ''));
    }
}
