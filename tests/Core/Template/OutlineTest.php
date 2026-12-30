<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Template;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Template\Outline;
use TaxmodDevelopment\Core\Template\Section;

final class OutlineTest extends TestCase
{
    public function testComposesBaseTypeAndTopicInPositionOrder(): void
    {
        $outline = Outline::compose([
            [new Section('intro', 'Einleitung', position: 10, required: true), new Section('sources', 'Quellen', form: 'sources', position: 90)],
            [new Section('assembly', 'Zusammenbau', form: 'list', position: 40)],
            [new Section('drivers', 'Treiber', form: 'table', position: 50)],
        ]);

        self::assertSame(['intro', 'assembly', 'drivers', 'sources'], array_map(static fn (Section $s): string => $s->key, $outline->sections));
    }

    public function testDeeperPartHidesButNeverRelaxes(): void
    {
        $outline = Outline::compose([
            [new Section('intro', 'Einleitung', required: true), new Section('problems', 'Probleme')],
            [new Section('intro', 'Anders', required: false), new Section('problems', 'Probleme', hidden: true)],
        ]);

        self::assertCount(1, $outline->sections);
        self::assertSame('Einleitung', $outline->sections[0]->heading);
        self::assertTrue($outline->sections[0]->required);
    }

    public function testDeeperPartMayMakeRequired(): void
    {
        $outline = Outline::compose([[new Section('manual', 'Handbuch')], [new Section('manual', 'Handbuch', required: true)]]);

        self::assertTrue($outline->sections[0]->required);
    }

    public function testGeneratedFormsAreNeverMissing(): void
    {
        $outline = Outline::compose([[new Section('sources', 'Quellen', form: 'sources', required: true), new Section('log', 'Logbuch', form: 'log', required: true),
            new Section('gallery', 'Ansichten', form: 'gallery', required: true), new Section('related', 'Verwandt', form: 'related', required: true)]]);

        self::assertSame([], $outline->missing([]));
    }

    public function testConceptLeavesSectionsAfterTheRevisionsOpen(): void
    {
        $outline = Outline::compose([[new Section('intro', 'Einleitung', required: true, position: 10), new Section('revisions', 'Revisionen', form: 'data', position: 50),
            new Section('conclusion', 'Fazit', required: true, position: 80), new Section('license', 'Lizenz', required: true, position: 90)]]);

        self::assertSame(['intro'], array_map(static fn (Section $s): string => $s->key, $outline->missing([], 'revisions')));
        self::assertSame(['intro', 'conclusion', 'license'], array_map(static fn (Section $s): string => $s->key, $outline->missing([])));
    }

    public function testMissingNamesEmptyRequiredSectionsButNotData(): void
    {
        $outline = Outline::compose([[
            new Section('intro', 'Einleitung', required: true),
            new Section('facts', 'Fakten', form: 'data', required: true),
            new Section('conclusion', 'Fazit', form: 'table', required: true),
        ]]);

        self::assertSame(['intro'], array_map(static fn (Section $s): string => $s->key, $outline->missing(['intro' => "  \n", 'conclusion' => 'Preis | 3 €'])));
    }

    public function testUnknownFormIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Section('x', 'X', form: 'video');
    }
}
