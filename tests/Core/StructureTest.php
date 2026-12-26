<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Structure;

final class StructureTest extends TestCase
{
    public function testEmptyOptionMissesEveryRole(): void
    {
        $structure = Structure::fromArray([]);

        self::assertFalse($structure->isComplete());
        self::assertCount(count(Structure::NODES) + count(Structure::FIELDS) + count(Structure::FORMS) + count(Structure::SOURCES), $structure->missing());
    }

    public function testKeepsOnlyPositiveIds(): void
    {
        $structure = Structure::fromArray(['project' => '149000104440', 'board_revision' => 0, 'dev_section' => 'x', 7 => 5]);

        self::assertSame(149000104440, $structure->id('project'));
        self::assertNull($structure->id('board_revision'));
        self::assertNull($structure->id('dev_section'));
        self::assertContains('board_revision', $structure->missing());
        self::assertNotContains('project', $structure->missing());
    }

    public function testCompleteWhenEveryRoleIsNamed(): void
    {
        $roles = array_fill_keys([...Structure::NODES, ...Structure::FIELDS, ...array_keys(Structure::FORMS), ...array_keys(Structure::SOURCES)], 1);

        self::assertTrue(Structure::fromArray($roles)->isComplete());
    }

    public function testFormOfAChoice(): void
    {
        $structure = Structure::fromArray(['dev_form_table' => 11, 'dev_form_data' => 12]);

        self::assertSame('table', $structure->formOf(11));
        self::assertSame('data', $structure->formOf(12));
        self::assertSame('text', $structure->formOf(99));
        self::assertSame('text', $structure->formOf(null));
    }
}
