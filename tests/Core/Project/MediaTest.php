<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Project;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Project\Media;

final class MediaTest extends TestCase
{
    public function testStoredFormAndBareId(): void
    {
        self::assertSame([24691, 24686], Media::ids(['media:24691', '24686', '', 'https://example.org/x.jpg']));
        self::assertSame(0, Media::id('media:'));
    }
}
