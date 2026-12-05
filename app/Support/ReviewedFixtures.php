<?php

namespace App\Support;

use App\Models\Fixture;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Federation decisions checked on 5 December 2026. All stored clocks are UTC. */
final class ReviewedFixtures
{
    public const DATE_ONLY = 'Kickoff time unconfirmed';

    // Reject only superseded feed clocks, leaving later changes and live updates open.
    private const OLD_CLOCKS = [
        1570410 => '2026-10-10 12:00:00', // La Liga, interrupted Rayo–Athletic
        1650511 => '2026-11-29 12:00:00', // FFK, snow delay
        1635087 => '2026-10-18 15:30:00', // NFSBiH, Velež–Borac
        1554235 => '2026-12-01 12:00:00', // FSS, Metalac–Voždovac
        1554241 => '2026-12-05 12:00:00', // FSS, Loznica–Metalac
    ];

    public const SERBIA_ROUND_22 = [1554246, 1554247, 1554248, 1554249, 1554250, 1554251, 1554252, 1554330];

    // HNS home club IDs. Two round-17 feeds repeat the first-leg orientation.
    private const HOME = [1590189 => 6255, 1595325 => 8599, 1595327 => 1020];

    public static function protects(int $apiId): bool
    {
        return isset(self::OLD_CLOCKS[$apiId]) || isset(self::HOME[$apiId])
            || in_array($apiId, [...self::SERBIA_ROUND_22, 1595257, 1595279, 1595290, 1595313, 1646877], true);
    }

    public static function rejects(?Fixture $fixture, array $data): bool
    {
        $id = (int) ($fixture?->api_fixture_id ?? $data['fixture']['id'] ?? 0);
        if (!self::protects($id)) {
            return false;
        }
        $incoming = $data['fixture'] ?? [];
        $status = FootballFixtureStatus::normalize($incoming['status']['short'] ?? null);
        $clock = isset($incoming['timestamp'])
            ? gmdate('Y-m-d H:i:s', (int) $incoming['timestamp'])
            : (isset($incoming['date']) ? CarbonImmutable::parse($incoming['date'])->utc()->toDateTimeString() : null);
        $old = in_array($id, self::SERBIA_ROUND_22, true) ? '2026-12-12 17:00:00' : (self::OLD_CLOCKS[$id] ?? null);
        if ($old !== null && $clock === $old) {
            return true;
        }
        if ($id === 1595313 && in_array($status, ['NS', 'TBD'], true)) {
            // HNS still marks Jarun–Uljanik postponed. Neither feed date was confirmed.
            return in_array($clock, ['2026-12-04 12:00:00', '2027-02-07 12:00:00'], true);
        }
        if (isset(self::HOME[$id]) && (int) ($data['teams']['home']['id'] ?? 0) !== self::HOME[$id]) {
            return true;
        }
        if ($id === 1595257 && ($data['goals']['home'] ?? null) === 2 && ($data['goals']['away'] ?? null) === 0) {
            return true;
        }
        // Do not replace the HNS or FFK award with an on-field score or played periods.
        return in_array($id, [1595279, 1646877], true) && $fixture?->status_short === 'AWD'
            && ($status !== 'AWD' || ($data['goals']['home'] ?? null) === 0 && ($data['goals']['away'] ?? null) === 3);
    }

    public static function dateOnly(Fixture $fixture): bool
    {
        return $fixture->status_short === 'TBD' && $fixture->status_long === self::DATE_ONLY;
    }

    /** A federation date without a time stays visible through the whole local day. */
    public static function upcoming(Builder $query, bool $confirmedOnly, \Carbon\CarbonInterface $now): Builder
    {
        return $query->where(fn ($q) => $q
            ->where(fn ($q) => $q->whereIn('status_short', $confirmedOnly ? ['NS'] : ['NS', 'TBD'])
                ->where('kick_off', '>=', $now))
            ->orWhere(fn ($q) => $q->where('status_short', 'TBD')->where('status_long', self::DATE_ONLY)
                ->where('kick_off', '>=', MatchTime::local($now)->startOfDay()->utc())));
    }
}
