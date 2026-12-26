<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Import;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Import\HeadingMap;
use TaxmodDevelopment\Core\Import\PostSplitter;

final class ImportTest extends TestCase
{
    private const POST = <<<'HTML'
<!-- wp:paragraph --><p>Vorspann &amp; mehr</p><!-- /wp:paragraph -->
<!-- wp:heading --><h2 class="wp-block-heading">Aufbau</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Erst SMD.</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Detail</h3><!-- /wp:heading -->
<!-- wp:image {"id":123,"sizeSlug":"large"} --><figure class="wp-block-image"><img src="x.jpg"/></figure><!-- /wp:image -->
<!-- wp:heading --><h2 class="wp-block-heading">Was übrig bleibt</h2><!-- /wp:heading -->
<!-- wp:list --><ul><li>a</li><li>b</li></ul><!-- /wp:list -->
HTML;

    public function testSplitsAtH2Only(): void
    {
        $parts = PostSplitter::split(self::POST);

        self::assertSame(['', 'Aufbau', 'Was übrig bleibt'], array_column($parts, 'heading'));
        self::assertSame('Vorspann & mehr', $parts[0]['text']);
        self::assertStringContainsString('Detail', $parts[1]['text']);
        self::assertSame([123], $parts[1]['images']);
        self::assertSame("a\n\nb", $parts[2]['text']);
    }

    public function testHeadingsMapByNameSynonymOrLeftover(): void
    {
        $map = new HeadingMap(['Zusammenbau', 'Logbuch', 'Fazit']);

        self::assertSame('Zusammenbau', $map->blockFor('Aufbau'));
        self::assertSame('Fazit', $map->blockFor(' fazit: '));
        self::assertSame('Logbuch', $map->blockFor('Log'));
        self::assertSame(HeadingMap::LEFTOVER, $map->blockFor('Was übrig bleibt'));
        self::assertSame(HeadingMap::LEFTOVER, $map->blockFor('Quellen'));
    }
}
