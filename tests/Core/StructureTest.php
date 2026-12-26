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
        self::assertCount(count(Structure::NODES) + count(Structure::FIELDS), $structure->missing());
    }

    public function testKeepsOnlyPositiveIds(): void
    {
        $structure = Structure::fromArray(['project' => '149000104440', 'revision' => 0, 'section' => 'x', 7 => 5]);

        self::assertSame(149000104440, $structure->id('project'));
        self::assertNull($structure->id('revision'));
        self::assertNull($structure->id('section'));
        self::assertContains('revision', $structure->missing());
        self::assertNotContains('project', $structure->missing());
    }

    public function testCompleteWhenEveryRoleIsNamed(): void
    {
        $roles = array_fill_keys([...Structure::NODES, ...Structure::FIELDS], 1);

        self::assertTrue(Structure::fromArray($roles)->isComplete());
    }
}
