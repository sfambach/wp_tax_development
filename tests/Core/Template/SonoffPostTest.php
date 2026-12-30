<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Template;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Template\Outline;
use TaxmodDevelopment\Core\Template\Renderer;
use TaxmodDevelopment\Core\Template\Section;
use TaxmodDevelopment\Core\Template\SiteMarkup;

/** The post of the Sonoff Zigbee Bridge practice test (29.12.2026), section by section as the project holds it. */
final class SonoffPostTest extends TestCase
{
    private const PICTURES = [
        24691 => ['id' => 24691, 'url' => 'https://example.org/bridge-schraeg.jpg', 'alt' => 'Bridge schräg', 'caption' => 'Gehäuse von schräg oben'],
        24686 => ['id' => 24686, 'url' => 'https://example.org/platine.jpg', 'alt' => 'Platine', 'caption' => ''],
        24700 => ['id' => 24700, 'url' => 'https://example.org/j3.jpg', 'alt' => 'J3 mit Stiftleiste', 'caption' => 'J3 gelötet'],
    ];

    private string $html = '';

    protected function setUp(): void
    {
        $sections = [
            new Section('intro', 'Einleitung', required: true),
            new Section('b147326', 'Ansichten', form: 'gallery'),
            new Section('facts', 'Fakten'),
            new Section('open', 'Öffnen und anschließen'),
            new Section('flash', 'Tasmota flashen'),
            new Section('ha', 'Home Assistant'),
            new Section('conclusion', 'Fazit', form: 'table'),
            new Section('related', 'Verwandte Beiträge', form: 'related'),
            new Section('manual', 'Handbuch', form: 'sources'),
            new Section('drivers', 'Treiber', form: 'sources'),
            new Section('sources', 'Quellen', form: 'sources'),
            new Section('log', 'Logbuch', form: 'log'),
        ];
        $texts = [
            'intro'      => ['text' => "Die SONOFF Zigbee Bridge Pro ist ein kleines Gateway.\n\nIch habe Tasmota aufgespielt.", 'images' => []],
            'b147326'    => ['text' => 'Gehäuse, Typenschild und Platine von oben und unten.', 'images' => [24691, 24686]],
            'facts'      => ['text' => "- Modell ZBBridge-P\n- Versorgung 5 V / 1 A über Micro-USB (nicht USB-C!)", 'images' => []],
            'open'       => ['text' => "### Gehäuse öffnen\nFüße abziehen.\n#### Anschluss\n\nAnschluss an den Adapter:\n3V3 → 3,3 V\nGND → GND", 'images' => [24700]],
            'flash'      => ['text' => "1. Bootmodus prüfen.\n\n2. Original sichern:\n```\nesptool --port /dev/ttyUSB0 -b 921600 read-flash 0 0x400000 original.bin\n```\n\n3. Tasmota schreiben.", 'images' => []],
            'ha'         => ['text' => "- Zigbee2MQTT: Port tcp://<IP-der-Bridge>:8888\n- mit TCPStart 8888,<IP-von-HA> nur Home Assistant zulassen\n\nMehr unter https://tasmota.github.io/docs/Zigbee/.", 'images' => []],
            'conclusion' => ['text' => "Punkt|Bewertung\nAufwand|ein Abend\nEmpfehlung|ja", 'images' => []],
            'manual'     => ['text' => 'Datenblatt: https://example.org/zbbridge-p.pdf', 'images' => []],
            'log'        => ['text' => "Beitrag erstellt\n29.12.2026: Inhalt aus Entwurf #21116 übernommen\n- Anleitung nachgebaut", 'images' => []],
            'sources'    => ['text' => "https://tasmota.github.io/docs/Zigbee/\nBlakadder: https://templates.blakadder.com/sonoff_ZBBridge-P.html", 'images' => []],
        ];
        $links  = [['url' => 'https://github.com/Koenkk/Z-Stack-firmware', 'title' => 'Z-Stack-Firmware']];
        $markup = SiteMarkup::build($sections, $texts, [24691], self::PICTURES, $links, 20392, '30.12.2026', 'Stefan', 1800000000, 24691);

        $this->html = (new Renderer())->render(Outline::compose([$sections]), array_map(static fn (array $t): string => $t['text'], $texts), $markup);
    }

    public function testParagraphsKeepTheirLines(): void
    {
        self::assertSame(1, substr_count($this->html, "<p>Anschluss an den Adapter:<br>\n3V3 → 3,3 V<br>\nGND → GND</p>"));
        self::assertStringContainsString('<p>Ich habe Tasmota aufgespielt.</p>', $this->html);
    }

    public function testListsAndStepsAndCode(): void
    {
        self::assertStringContainsString('<li>Versorgung 5 V / 1 A über Micro-USB (nicht USB-C!)</li>', $this->html);
        self::assertStringContainsString('<!-- wp:list {"ordered":true} -->', $this->html);
        self::assertStringContainsString('<li>Original sichern:</li>', $this->html);
        self::assertStringContainsString('<ol class="wp-block-list" start="3">', $this->html);
        self::assertStringContainsString('<pre class="wp-block-code"><code>esptool --port /dev/ttyUSB0 -b 921600 read-flash 0 0x400000 original.bin</code></pre>', $this->html);
    }

    public function testPlaceholdersStayAsText(): void
    {
        self::assertStringContainsString('tcp://&lt;IP-der-Bridge&gt;:8888', $this->html);
        self::assertStringContainsString('TCPStart 8888,&lt;IP-von-HA&gt;', $this->html);
    }

    public function testAddressInTextIsALink(): void
    {
        self::assertStringContainsString('<a href="https://tasmota.github.io/docs/Zigbee/">https://tasmota.github.io/docs/Zigbee/</a>.', $this->html);
    }

    public function testTable(): void
    {
        self::assertStringContainsString('<thead><tr><th>Punkt</th><th>Bewertung</th></tr></thead><tbody><tr><td>Aufwand</td><td>ein Abend</td></tr>', $this->html);
    }

    public function testGalleryAndSectionPictures(): void
    {
        self::assertStringContainsString('<!-- wp:gallery {"linkTo":"none"} -->', $this->html);
        self::assertStringContainsString('<p>Gehäuse, Typenschild und Platine von oben und unten.</p>', $this->html);
        self::assertStringContainsString('alt="Platine" class="wp-image-24686"/></figure>', $this->html);
        self::assertStringNotContainsString('wp-image-24691', $this->html, 'the featured image stays out of the gallery');
        self::assertStringContainsString('<!-- wp:image {"id":24700,"sizeSlug":"large","linkDestination":"none"} -->', $this->html);
        self::assertLessThan(strpos($this->html, 'Tasmota flashen'), strpos($this->html, 'wp-image-24700'));
    }

    public function testSourcesWithAiNoteAhead(): void
    {
        $note    = strpos($this->html, '<!-- wp:block {"ref":20392} /-->');
        $heading = strpos($this->html, '<h2 class="wp-block-heading">Quellen</h2>');

        self::assertNotFalse($note);
        self::assertLessThan($heading, $note);
        self::assertStringContainsString('<!-- wp:wpls/sources-table {"displayFormat":"list"} /-->', $this->html);
        self::assertStringContainsString('<!-- wp:wpls/extra-sources {"links":[{"url":"https://github.com/Koenkk/Z-Stack-firmware","title":"Z-Stack-Firmware"},{"url":"https://templates.blakadder.com/sonoff_ZBBridge-P.html","title":"Blakadder"}]} /-->', $this->html);
        self::assertStringNotContainsString('<p>https://templates.blakadder.com', $this->html);
    }

    public function testFurtherSourceSectionsAreLinkListsOrDropOut(): void
    {
        self::assertSame(1, substr_count($this->html, 'wp:wpls/sources-table'));
        self::assertSame(1, substr_count($this->html, '{"ref":20392}'));
        self::assertStringContainsString('<li><a href="https://example.org/zbbridge-p.pdf">Datenblatt</a></li>', $this->html);
        self::assertStringNotContainsString('Treiber', $this->html);
    }

    public function testBoardProjectGalleryTakesTheMaterialPictures(): void
    {
        $sections = [new Section('views', 'Ansichten', form: 'gallery')];
        $texts    = ['views' => ['text' => '', 'images' => [24686]]];
        $markup   = SiteMarkup::build($sections, $texts, [], self::PICTURES, [], 0, '', '', 0, 24700, [24700, 24691]);

        self::assertStringContainsString('wp-image-24691', $markup['views']);
        self::assertStringNotContainsString('wp-image-24700', $markup['views'], 'the featured image stays out');
        self::assertStringNotContainsString('wp-image-24686', $markup['views'], 'the materials win over the section pictures');
    }

    public function testSubHeadings(): void
    {
        self::assertStringContainsString("<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">Gehäuse öffnen</h3>", $this->html);
        self::assertStringContainsString('<p>Füße abziehen.</p>', $this->html);
        self::assertStringContainsString('<h4 class="wp-block-heading">Anschluss</h4>', $this->html);
        self::assertStringNotContainsString('####', $this->html);
    }

    public function testHashLinesInCodeStayCode(): void
    {
        $html = \TaxmodDevelopment\Core\Template\TextBlocks::of("Skript:\n```\n### no heading\n```");

        self::assertStringContainsString('<code>### no heading</code>', $html);
        self::assertStringNotContainsString('wp:heading', $html);
    }

    public function testRelatedPosts(): void
    {
        self::assertStringContainsString('<!-- wp:wp-usefull-blocks/ub-related-posts {"showImage":false} /-->', $this->html);
    }

    public function testLogbook(): void
    {
        self::assertStringContainsString('"date":"29.12.2026","comment":"Inhalt aus Entwurf #21116 übernommen","author":"Stefan","changedAt":1800000000', $this->html);
        self::assertStringContainsString('"date":"30.12.2026","comment":"Anleitung nachgebaut"', $this->html);
        self::assertStringNotContainsString('Beitrag erstellt', $this->html);
        self::assertStringNotContainsString('<p>Anleitung nachgebaut', $this->html);
    }
}
