<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Project;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Project\DeviceSteps;

final class DeviceStepsTest extends TestCase
{
    public function testOneStepPerConnectionSlotMemoryAndChip(): void
    {
        $steps = DeviceSteps::of([
            ['kind' => DeviceSteps::CONNECTION, 'name' => 'Gameport', 'count' => 1],
            ['kind' => DeviceSteps::SLOT, 'name' => 'ISA 8 Bit', 'count' => 4],
            ['kind' => DeviceSteps::MEMORY, 'name' => 'SIMM 30', 'count' => 2],
            ['kind' => DeviceSteps::ONBOARD, 'name' => 'FM-Synthese', 'chip' => 'YM3812'],
            ['kind' => DeviceSteps::ONBOARD, 'name' => '', 'chip' => 'CMS'],
        ]);

        self::assertSame([
            'Anschluss Gameport funktioniert',
            '4× Steckplatz ISA 8 Bit funktioniert',
            '2× Speichersteckplatz SIMM 30 funktioniert',
            'FM-Synthese (YM3812) funktioniert',
            'CMS funktioniert',
        ], $steps);
    }

    public function testEmptyAndDoubleRowsAreLeftOut(): void
    {
        self::assertSame(['Anschluss Line-Out funktioniert'], DeviceSteps::of([
            ['kind' => DeviceSteps::CONNECTION, 'name' => 'Line-Out'],
            ['kind' => DeviceSteps::CONNECTION, 'name' => 'Line-Out'],
            ['kind' => DeviceSteps::ONBOARD, 'name' => ' ', 'chip' => ''],
        ]));
    }
}
