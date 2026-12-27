<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Import;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Import\SourceLinks;

final class SourceLinksTest extends TestCase
{
    public function testExtraSourcesFirstThenOutsideLinksOfTheText(): void
    {
        $content = '<p>See <a href="https://www.vogons.org/viewtopic.php?t=1#p2">Vogons</a>, <a href="https://www.fambach.net/rtc8088/">own</a>, '
            . '<a href="#top">up</a> and <a href="mailto:x@y.z">mail</a> and <a href="https://GitHub.com/sfambach/x/">repo</a>.</p>';
        $blocks  = [['blockName' => 'core/group', 'attrs' => [], 'innerBlocks' => [
            ['blockName' => 'wpls/extra-sources', 'attrs' => ['links' => [['url' => 'https://example.org/datasheet.pdf', 'title' => 'Datasheet']]], 'innerBlocks' => []],
        ]]];

        self::assertSame([
            'https://example.org/datasheet.pdf'         => 'Datasheet',
            'https://www.vogons.org/viewtopic.php?t=1'  => 'Vogons',
            'https://github.com/sfambach/x'             => 'repo',
        ], SourceLinks::of($content, $blocks, 'www.fambach.net'));
    }

    public function testTheSameAddressOnce(): void
    {
        $content = '<a href="https://a.de/x/">A</a><a href="https://a.de/x">A again</a>';

        self::assertSame(['https://a.de/x' => 'A'], SourceLinks::of($content, [], 'fambach.net'));
    }
}
