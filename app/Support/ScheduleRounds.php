<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

final class ScheduleRounds
{
    public const LIVE = ['1H', '2H', 'HT', 'ET', 'BT', 'P', 'LIVE'];

    /** Only rounds with a live or upcoming match belong in the selector.
     * Keep completed games from a partially played round alongside its fixtures.
     */
    public static function pages(Builder $season, bool $confirmedOnly, CarbonInterface $now, ?array $featured): array
    {
        $pending = (clone $season)->where(function ($q) use ($confirmedOnly, $now) {
            $q->where(fn ($q) => ReviewedFixtures::upcoming($q, $confirmedOnly, $now))
                ->orWhereIn('status_short', self::LIVE);
        })->orderBy('kick_off')->orderBy('id')->toBase()->get(['id', 'round', 'kick_off']);

        $pages = [];
        foreach ($pending as $row) {
            $round = trim((string) $row->round);
            if ($round === '') {
                $month = MatchTime::local($row->kick_off);
                $key = 'mjesec-'.$month->format('Y-m');
                $label = 'Bez oznake kola · '.$month->format('m.Y.');
            } else {
                $identity = ResultRounds::identity($round);
                $key = $identity['key'];
                $label = $identity['label'];
            }
            $pages[$key] ??= ['key' => $key, 'label' => $label, 'ids' => [], 'rounds' => []];
            $pages[$key]['ids'][] = $row->id;
            if ($round !== '') {
                $pages[$key]['rounds'][$row->round] = $row->round;
            }
        }

        // Regional hubs already identify the regular round when a catch-up
        // comes first. Keep that default and link the catch-up separately.
        $preferred = (string) ($featured['number'] ?? '');
        $default = isset($pages[$preferred]) ? $preferred : (string) array_key_first($pages);
        return [$pages, $default];
    }

    public static function fixtures(Builder $season, array $page, CarbonInterface $now): \Illuminate\Database\Eloquent\Collection
    {
        return $season->where(function ($q) use ($page, $now) {
            $q->whereIn('id', $page['ids']);
            if ($page['rounds']) {
                $q->orWhere(fn ($q) => $q->whereIn('round', $page['rounds'])
                    ->where(fn ($q) => $q->whereIn('status_short', ['PST', 'CANC', 'ABD', 'INT', 'SUSP'])
                        ->orWhere(fn ($q) => $q->whereIn('status_short', LeagueSeason::RESULTS)->where('kick_off', '<=', $now))));
            }
        })->orderBy('kick_off')->orderBy('id')->get();
    }
}
