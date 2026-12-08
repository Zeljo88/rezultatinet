<?php

namespace App\Support;

final class CountryAccess
{
    // Use only the server's client address. Never accept a caller's forwarding header.
    public static function denied(string $address): bool
    {
        $ip = @inet_pton($address);
        if ($ip === false) {
            return false;
        }
        if (str_starts_with($ip, str_repeat("\0", 10)."\xff\xff")) {
            $ip = substr($ip, 12);
        }
        static $networks = [];
        foreach (['cn', 'sg'] as $country) {
            $networks[$country] ??= require __DIR__."/../../resources/data/$country-ranges.php";
            if (self::contains($networks[$country][strlen($ip)], $ip)) {
                return true;
            }
        }
        return false;
    }

    private static function contains(array $ranges, string $ip): bool
    {
        $key = bin2hex($ip);
        $lo = 0;
        $hi = count($ranges) - 1;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            [$start, $end] = $ranges[$mid];
            if (strcmp($key, $start) < 0) {
                $hi = $mid - 1;
            } elseif (strcmp($key, $end) > 0) {
                $lo = $mid + 1;
            } else {
                return true;
            }
        }
        return false;
    }
}
