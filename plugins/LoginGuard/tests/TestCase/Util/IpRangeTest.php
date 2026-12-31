<?php
declare(strict_types=1);

namespace LoginGuard\Test\TestCase\Util;

use Cake\TestSuite\TestCase;
use LoginGuard\Util\IpRange;
use PHPUnit\Framework\Attributes\DataProvider;

class IpRangeTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function containsProvider(): array
    {
        return [
            'exact' => ['203.0.113.7', '203.0.113.7', true],
            'other' => ['203.0.113.7', '203.0.113.8', false],
            'in /24' => ['203.0.113.7', '203.0.113.0/24', true],
            'outside /24' => ['203.0.114.7', '203.0.113.0/24', false],
            'in /20, partial byte' => ['10.0.15.255', '10.0.0.0/20', true],
            'outside /20' => ['10.0.16.0', '10.0.0.0/20', false],
            'ipv6 spelling' => ['2001:db8::1', '2001:0DB8:0:0::1', true],
            'ipv6 range' => ['2001:db8:1::5', '2001:db8::/32', true],
            'other family' => ['203.0.113.7', '2001:db8::/32', false],
            'bad prefix never matches' => ['203.0.113.7', '1.2.3.4/abc', false],
            'prefix too long' => ['203.0.113.7', '203.0.113.7/33', false],
            'empty' => ['203.0.113.7', '', false],
        ];
    }

    #[DataProvider('containsProvider')]
    public function testContains(string $ip, string $range, bool $expected): void
    {
        $this->assertSame($expected, IpRange::contains($ip, [$range]));
    }

    public function testNormalize(): void
    {
        $this->assertSame('2001:db8::1', IpRange::normalize(' 2001:0DB8:0:0::1 '));
        $this->assertSame('203.0.113.0/24', IpRange::normalize('203.0.113.99/24'));
        $this->assertSame('203.0.113.7', IpRange::normalize('203.0.113.7/32'));
        $this->assertNull(IpRange::normalize('not an ip'));
        $this->assertNull(IpRange::normalize('203.0.113.7/24/1'));
    }

    public function testIsNarrowEnough(): void
    {
        $this->assertTrue(IpRange::isNarrowEnough('10.1.0.0/16'));
        $this->assertFalse(IpRange::isNarrowEnough('10.0.0.0/15'));
        $this->assertFalse(IpRange::isNarrowEnough('0.0.0.0/0'));
        $this->assertTrue(IpRange::isNarrowEnough('2001:db8::/32'));
        $this->assertFalse(IpRange::isNarrowEnough('2001::/16'));
    }
}
