<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Project;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Project\ReleaseClaim;

final class ReleaseClaimTest extends TestCase
{
    public function testNotReleasedOffersReleaseAndShowsTheDateOnly(): void
    {
        $claims = ReleaseClaim::claims(10, 11, false, 'https://x/release', 'Freigeben', 'Freigabe zurücknehmen', 'nur Anzeige');

        self::assertSame(['label' => 'Freigeben', 'url' => 'https://x/release', 'head' => true], $claims[10]);
        self::assertSame(['label' => 'nur Anzeige', 'url' => '', 'head' => true], $claims[11]);
    }

    public function testReleasedOffersTheWayBack(): void
    {
        self::assertSame('Freigabe zurücknehmen', ReleaseClaim::claims(10, 11, true, 'u', 'Freigeben', 'Freigabe zurücknehmen', 'a')[10]['label']);
    }

    public function testWithoutTheRightBothStayReadOnly(): void
    {
        $claims = ReleaseClaim::claims(10, 11, true, '', 'Freigeben', 'Freigabe zurücknehmen', 'a');

        self::assertSame('', $claims[10]['url']);
        self::assertSame('', $claims[11]['url']);
    }

    public function testMissingRolesClaimNothing(): void
    {
        self::assertSame([], ReleaseClaim::claims(0, 0, false, 'u', 'a', 'b', 'c'));
    }

    public function testShownDate(): void
    {
        self::assertSame('01.01.2027 20:45', ReleaseClaim::shownDate('2027-01-01 20:45'));
        self::assertSame('01.01.2027 20:45', ReleaseClaim::shownDate('2027-01-01T20:45:00'));
        self::assertSame('27.12.2026', ReleaseClaim::shownDate('2026-12-27'));
        self::assertSame('', ReleaseClaim::shownDate(''));
    }

    public function testStoredTick(): void
    {
        self::assertTrue(ReleaseClaim::isReleased('1'));
        self::assertTrue(ReleaseClaim::isReleased('true'));
        self::assertFalse(ReleaseClaim::isReleased(''));
        self::assertFalse(ReleaseClaim::isReleased(null));
    }
}
