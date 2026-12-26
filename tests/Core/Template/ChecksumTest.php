<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Template;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Template\Checksum;

final class ChecksumTest extends TestCase
{
    public function testWhitespaceDoesNotCount(): void
    {
        self::assertSame(Checksum::of("Ein  Text\nmit\u{00A0}Umbruch "), Checksum::of('Ein Text mit Umbruch'));
    }

    public function testStates(): void
    {
        $stored = Checksum::of('alt');

        self::assertSame('current', Checksum::state($stored, 'alt', 'alt'));
        self::assertSame('outdated', Checksum::state($stored, 'alt', 'neu'));
        self::assertSame('edited', Checksum::state($stored, 'von Hand', 'alt'));
        self::assertSame('edited_outdated', Checksum::state($stored, 'von Hand', 'neu'));
    }
}
