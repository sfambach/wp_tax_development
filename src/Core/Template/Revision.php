<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Template;

/** A revision as the post shows it: the newest released one open, every older one folded with one sentence of change. */
final class Revision
{
    public function __construct(
        public readonly int $record,
        public readonly string $name,
        public readonly bool $released,
        public readonly string $change = '',
    ) {
    }
}
