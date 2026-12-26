<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Template;

/**
 * One heading of an outline: which building block fills it, in which form, and whether the post needs it.
 *
 * Required and hidden belong to the section in its list, not to the building block (Stefan 26.12.2026).
 */
final class Section
{
    public const FORMS = ['text', 'table', 'list', 'gallery', 'sources', 'related', 'log', 'data'];

    public function __construct(
        public readonly string $key,
        public readonly string $heading,
        public readonly int $level = 2,
        public readonly string $form = 'text',
        public readonly bool $required = false,
        public readonly bool $hidden = false,
        public readonly int $position = 0,
        public readonly string $help = '',
        public readonly string $preset = '',
    ) {
        if ($key === '') {
            throw new \InvalidArgumentException('A section needs a key.');
        }

        if (! in_array($form, self::FORMS, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown form «%s».', $form));
        }
    }

    public function hiddenCopy(): self
    {
        return new self($this->key, $this->heading, $this->level, $this->form, $this->required, true, $this->position, $this->help, $this->preset);
    }
}
