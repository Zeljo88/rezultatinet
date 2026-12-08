<?php

namespace Tests\Unit;

use App\Support\CountryAccess;
use PHPUnit\Framework\TestCase;

final class CountryAccessTest extends TestCase
{
    public function test_both_families_mapped_addresses_and_neighbouring_regions(): void
    {
        foreach (['114.114.114.114', '223.5.5.5', '::ffff:114.114.114.114', '2400:3200::1', '2001:250::1',
            '165.21.83.88', '43.165.65.10', '::ffff:165.21.83.88', '2001:208::1'] as $ip) {
            self::assertTrue(CountryAccess::denied($ip), $ip);
        }
        foreach (['127.0.0.1', '::1', '8.8.8.8', '66.249.66.1', '2001:4860:4860::8888',
            '203.198.7.66', '168.95.1.1', '::ffff:8.8.8.8', '', 'invalid'] as $ip) {
            self::assertFalse(CountryAccess::denied($ip), $ip);
        }
    }

    public function test_all_ranges_are_sorted_disjoint_and_include_both_edges(): void
    {
        foreach (['cn', 'sg'] as $country) {
            $this->checkRanges(require __DIR__."/../../resources/data/$country-ranges.php");
        }
    }

    private function checkRanges(array $lists): void
    {
        foreach ([4, 16] as $bytes) {
            self::assertGreaterThan(300, count($lists[$bytes]));
            $previous = '';
            foreach ($lists[$bytes] as [$start, $end]) {
                self::assertTrue(strcmp($previous, $start) < 0 && strcmp($start, $end) <= 0);
                foreach ([$start, $end] as $edge) {
                    self::assertSame($bytes * 2, strlen($edge));
                    self::assertTrue(CountryAccess::denied(inet_ntop(hex2bin($edge))));
                }
                $previous = $end;
            }
        }
    }
}
