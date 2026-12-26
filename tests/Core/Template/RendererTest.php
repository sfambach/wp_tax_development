<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Template;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Template\Checksum;
use TaxmodDevelopment\Core\Template\Outline;
use TaxmodDevelopment\Core\Template\Renderer;
use TaxmodDevelopment\Core\Template\Revision;
use TaxmodDevelopment\Core\Template\Section;

final class RendererTest extends TestCase
{
    public function testEmptyOptionalSectionDropsOut(): void
    {
        $html = (new Renderer())->render(Outline::compose([[new Section('intro', 'Einleitung', required: true), new Section('problems', 'Probleme')]]), ['intro' => 'Hallo']);

        self::assertStringContainsString('Einleitung', $html);
        self::assertStringNotContainsString('Probleme', $html);
    }

    public function testSectionRemembersItsChecksumAndEscapes(): void
    {
        $html = (new Renderer())->render(Outline::compose([[new Section('intro', 'Einleitung')]]), ['intro' => "A <b> & B\n\nZweiter"]);

        self::assertStringContainsString('"taxmodDev":{"section":"intro","sum":"' . Checksum::of("A <b> & B\n\nZweiter") . '"}', $html);
        self::assertStringContainsString('<p>A &lt;b&gt; &amp; B</p>', $html);
        self::assertSame(2, substr_count($html, '<!-- wp:paragraph -->'));
    }

    public function testTableAndListAndLevel(): void
    {
        $html = (new Renderer())->render(Outline::compose([[
            new Section('conclusion', 'Fazit', level: 3, form: 'table'),
            new Section('assembly', 'Zusammenbau', form: 'list'),
        ]]), ['conclusion' => "Wert | Ergebnis\nPreis | 3 €", 'assembly' => "- erst SMD\n- dann THT"]);

        self::assertStringContainsString('<!-- wp:heading {"level":3} -->', $html);
        self::assertStringContainsString('<thead><tr><th>Wert</th><th>Ergebnis</th></tr></thead><tbody><tr><td>Preis</td><td>3 €</td></tr></tbody>', $html);
        self::assertSame(2, substr_count($html, '<!-- wp:list-item -->'));
    }

    public function testDataBlockComesFromTheBoundary(): void
    {
        $html = (new Renderer())->render(Outline::compose([[new Section('facts', 'Fakten', form: 'data')]]), [], ['facts' => '<!-- wp:taxmod/record {"record":1} /-->']);

        self::assertStringContainsString('<!-- wp:taxmod/record {"record":1} /-->', $html);
    }

    public function testNewestReleasedRevisionOpenOlderFolded(): void
    {
        $html = (new Renderer())->render(
            Outline::compose([[new Section('revisions', 'Revisionen', form: 'data')]]),
            [],
            ['revision:3' => 'R3', 'revision:2' => 'R2', 'revision:1' => 'R1'],
            [new Revision(3, 'Rev 3', false, 'in Arbeit'), new Revision(2, 'Rev 2', true, 'Slotblech'), new Revision(1, 'Rev 1', true)],
        );

        self::assertStringContainsString("<h3 class=\"wp-block-heading\">Rev 2</h3>\n<!-- /wp:heading -->\nR2\n<!-- wp:details -->", $html);
        self::assertStringContainsString('<summary>Rev 3 – in Arbeit</summary>', $html);
        self::assertStringContainsString('<summary>Rev 1</summary>', $html);
        self::assertSame(2, substr_count($html, '<!-- wp:details -->'));
    }

    public function testNoDoubleDashInsideBlockComment(): void
    {
        $html = (new Renderer())->render(Outline::compose([[new Section('intro', 'A -- B')]]), ['intro' => 'x']);

        self::assertDoesNotMatchRegularExpression('/<!-- wp:group [^>]*--[^>]* -->/', str_replace(' -->', '', $html));
    }
}
