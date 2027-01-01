<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core\Project;

use PHPUnit\Framework\TestCase;
use TaxmodDevelopment\Core\Project\WholeVersion;

final class WholeVersionTest extends TestCase
{
    public function testAPointNumberBecomesTheNextWholeOne(): void
    {
        self::assertSame('1.0', WholeVersion::next('0.4'));
        self::assertSame('2.0', WholeVersion::next('1.3'));
        self::assertSame('Rev 1.0', WholeVersion::next('Rev 0.1'));
        self::assertSame('v3.0', WholeVersion::next('v2.5'));
        self::assertSame('2.0.0', WholeVersion::next('1.2.3'));
    }

    public function testAWholeEmptyOrForeignNumberIsLeft(): void
    {
        foreach (['1.0', '2', 'Rev 5', 'v1', '', 'A', '1.0.0', 'Rev 1.x'] as $version) {
            self::assertSame('', WholeVersion::next($version), $version);
        }
    }

    public function testANumberAnotherRevisionCarriesIsNotProposed(): void
    {
        self::assertSame('', WholeVersion::next('0.4', ['0.3', '1.0']));
        self::assertSame('', WholeVersion::next('0.4', ['Rev 1']));
        self::assertSame('1.0', WholeVersion::next('0.4', ['0.3', '2.0']));
    }

    public function testTheWordFollowsTheNumber(): void
    {
        self::assertSame('Hauptplatine 1.0', WholeVersion::relabel('Hauptplatine 0.4', '0.4', '1.0'));
        self::assertSame('MCEBlaster Rev 1.0', WholeVersion::relabel('MCEBlaster Rev 0.1', 'Rev 0.1', 'Rev 1.0'));
        self::assertSame('Nano 10.4', WholeVersion::relabel('Nano 10.4', '0.4', '1.0'));
        self::assertSame('Hauptplatine', WholeVersion::relabel('Hauptplatine', '0.4', '1.0'));
    }
}
