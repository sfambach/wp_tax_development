<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Project;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Project\ReleaseGate;
use TaxmodDevelopment\Core\Project\SectionReader;
use TaxmodDevelopment\Core\Project\TextReader;
use TaxmodDevelopment\Core\Structure;
use TaxmodDevelopment\Core\Template\Section;

final class ReaderTest extends TestCase
{
    private function structure(): Structure
    {
        return Structure::fromArray([
            'dev_section_heading' => 1, 'dev_section_level' => 2, 'dev_section_form' => 3, 'dev_section_block' => 4,
            'dev_section_required' => 5, 'dev_section_hidden' => 6, 'dev_section_position' => 7, 'dev_section_help' => 8,
            'dev_form_table' => 90, 'dev_text_block' => 20, 'dev_text_text' => 21, 'dev_text_checksum' => 22, 'dev_text_images' => 23,
        ]);
    }

    public function testSectionsKeyedByBlockOrHeading(): void
    {
        $sections = (new SectionReader($this->structure()))->sections([100, 101, 102], [
            100 => [1 => ['Fazit'], 3 => ['90'], 4 => ['555'], 5 => ['1'], 2 => ['3']],
            101 => [1 => ['Treiber (DOS)'], 6 => ['1'], 7 => ['45'], 8 => ['Wo gibt es ihn?']],
            102 => [1 => ['  ']],
        ]);

        self::assertCount(2, $sections);
        self::assertSame('b555', $sections[0]->key);
        self::assertSame('table', $sections[0]->form);
        self::assertTrue($sections[0]->required);
        self::assertSame(3, $sections[0]->level);
        self::assertSame(10, $sections[0]->position);
        self::assertSame('h-treiber-dos', $sections[1]->key);
        self::assertTrue($sections[1]->hidden);
        self::assertSame(45, $sections[1]->position);
        self::assertSame('Wo gibt es ihn?', $sections[1]->help);
        self::assertInstanceOf(Section::class, $sections[1]);
    }

    public function testTextsByBlock(): void
    {
        $texts = (new TextReader($this->structure()))->texts([7, 8], [
            7 => [20 => ['555'], 21 => ['Gut.'], 22 => ['abc'], 23 => ['11', '12']],
            8 => [21 => ['ohne Baustein']],
        ]);

        self::assertSame(['b555' => ['record' => 7, 'text' => 'Gut.', 'sum' => 'abc', 'images' => [11, 12]]], $texts);
    }

    public function testTextsOfOneBlockFollowEachOther(): void
    {
        $texts = (new TextReader($this->structure()))->texts([7, 8], [
            7 => [20 => ['555'], 21 => ['Erster.'], 22 => ['abc'], 23 => ['11']],
            8 => [20 => ['555'], 21 => ['Zweiter.'], 22 => ['def'], 23 => ['12', '11']],
        ]);

        self::assertSame(['b555' => ['record' => 7, 'text' => "Erster.\n\nZweiter.", 'sum' => '', 'images' => [11, 12]]], $texts);
    }

    public function testReleaseGateOffAnswersEvery(): void
    {
        self::assertNull(ReleaseGate::released([1, 2], [], false));
        self::assertSame([2], ReleaseGate::released([1, 2, 3], [2 => true, 3 => false], true));
        self::assertSame([], ReleaseGate::released([1], [], true));
    }
}
