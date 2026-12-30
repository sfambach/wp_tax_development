<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Template;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Template\TextBlocks;

/** ISA-WLAN test 30.12.2026: a list right under its intro line, bold text, a table under a sentence. */
final class TextBlocksTest extends TestCase
{
    public function testListRightUnderAnIntroLine(): void
    {
        $html = TextBlocks::of("Was die Karte können muss:\n- **Broadcasts:** auch ARP\n- Treiber\n  aus DOS-Zeiten");

        self::assertStringContainsString("<p>Was die Karte können muss:</p>", $html);
        self::assertStringContainsString('<li><strong>Broadcasts:</strong> auch ARP</li>', $html);
        self::assertStringContainsString('<li>Treiber aus DOS-Zeiten</li>', $html);
        self::assertStringNotContainsString('**', $html);
    }

    public function testTableRightUnderASentence(): void
    {
        $html = TextBlocks::of("Vergleich:\n| Karte | Preis |\n|---|---|\n| A | 5 € |");

        self::assertStringContainsString('<p>Vergleich:</p>', $html);
        self::assertStringContainsString('<th>Karte</th>', $html);
    }

    public function testBoldAndLinksInTableCells(): void
    {
        $html = TextBlocks::of("| Karte | Quelle |\n|---|---|\n| **PicoGUS** | [Repo](https://github.com/polpo/picogus) |");

        self::assertStringContainsString('<td><strong>PicoGUS</strong></td>', $html);
        self::assertStringContainsString('<td><a href="https://github.com/polpo/picogus">Repo</a></td>', $html);
    }

    public function testBoldInAParagraphAndStarsAlone(): void
    {
        self::assertStringContainsString('<p>Das ist <strong>wichtig</strong>, 2 * 3 = 6.</p>', TextBlocks::of('Das ist **wichtig**, 2 * 3 = 6.'));
    }
}
