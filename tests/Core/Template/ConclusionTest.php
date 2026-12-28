<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Template;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Template\Conclusion;

final class ConclusionTest extends TestCase
{
    public function testAnEmptyConclusionGetsHeadAndFacts(): void
    {
        self::assertSame("Punkt | Ergebnis\nPreis je Stück | 1.234,50 €\nLötdauer je Stück | 45 min", Conclusion::prefill('', '1.234,50 €', '45 min'));
    }

    public function testOnlyEmptyCellsAreFilledAndOwnRowsStay(): void
    {
        $text = "Punkt | Ergebnis\nPreis je Stück | 9,99 € (Bausatz)\nLötdauer je Stück |\nErfolg | ja";

        self::assertSame("Punkt | Ergebnis\nPreis je Stück | 9,99 € (Bausatz)\nLötdauer je Stück | 30 min\nErfolg | ja", Conclusion::prefill($text, '12,00 €', '30 min'));
    }

    public function testWithoutFactsTheTextStays(): void
    {
        self::assertSame("A | B\nx | y", Conclusion::prefill("A | B\nx | y", null, ''));
    }
}
