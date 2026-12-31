<?php
declare(strict_types=1);

namespace LoginGuard\Util;

/**
 * Exact IPv4/IPv6 addresses and CIDR ranges.
 */
class IpRange
{
    /**
     * @param string $ip IP address
     * @param array<string> $ranges Addresses or CIDR ranges; invalid entries never match
     * @return bool
     */
    public static function contains(string $ip, array $ranges): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach ($ranges as $range) {
            $parsed = self::parse((string)$range);
            if ($parsed === null || strlen($parsed[0]) !== strlen($bin)) {
                continue;
            }
            if (self::network($bin, $parsed[1]) === self::network($parsed[0], $parsed[1])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Canonical spelling (lower case, shortest IPv6, network address of a range), so that the same
     * address always compares equal. Null when it isn't an address or range.
     *
     * @param string $range Address or CIDR range
     * @return string|null
     */
    public static function normalize(string $range): ?string
    {
        $parsed = self::parse($range);
        if ($parsed === null) {
            return null;
        }
        [$bin, $bits] = $parsed;
        if ($bits === strlen($bin) * 8) {
            return (string)inet_ntop($bin);
        }

        return inet_ntop(self::network($bin, $bits)) . '/' . $bits;
    }

    /**
     * @param string $range Address or CIDR range
     * @param int $minBitsV4 Smallest prefix accepted for IPv4
     * @param int $minBitsV6 Smallest prefix accepted for IPv6
     * @return bool False when invalid too
     */
    public static function isNarrowEnough(string $range, int $minBitsV4 = 16, int $minBitsV6 = 32): bool
    {
        $parsed = self::parse($range);

        return $parsed !== null && $parsed[1] >= (strlen($parsed[0]) === 4 ? $minBitsV4 : $minBitsV6);
    }

    /**
     * @param string $range Address or CIDR range
     * @return array{0: string, 1: int}|null Packed address and prefix length
     */
    private static function parse(string $range): ?array
    {
        $parts = explode('/', trim($range));
        $bin = @inet_pton($parts[0]);
        if ($bin === false || count($parts) > 2) {
            return null;
        }
        $max = strlen($bin) * 8;
        if (!isset($parts[1])) {
            return [$bin, $max];
        }
        if (!ctype_digit($parts[1]) || (int)$parts[1] > $max) {
            return null;
        }

        return [$bin, (int)$parts[1]];
    }

    /**
     * @param string $bin Packed address
     * @param int $bits Prefix length
     * @return string Packed address with the host bits cleared
     */
    private static function network(string $bin, int $bits): string
    {
        $mask = str_repeat("\xff", intdiv($bits, 8));
        if ($bits % 8 !== 0) {
            $mask .= chr(0xFF << 8 - $bits % 8 & 0xFF);
        }

        return $bin & str_pad($mask, strlen($bin), "\0");
    }
}
