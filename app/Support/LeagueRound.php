<?php

namespace App\Support;

use App\Models\Fixture;
use App\Models\League;
use Carbon\CarbonInterface;

final class LeagueRound
{
    private const LIVE = ['1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE'];

    private const PAGE_ZONES = [
        'premijer-liga-bih' => 'Europe/Sarajevo',
        'snl' => 'Europe/Ljubljana',
        'superliga-srbija' => 'Europe/Belgrade',
        'prva-liga-srbija' => 'Europe/Belgrade',
    ];

    public static function forPage(string $slug, League $league, ?int $season): ?array
    {
        return isset(self::PAGE_ZONES[$slug]) ? self::forSeason($league, $season, zone: self::PAGE_ZONES[$slug]) : null;
    }

    public static function homepage(): array
    {
        $leagues = League::whereIn('api_league_id', [210, 315])->get()->keyBy('api_league_id');
        $sections = [];
        foreach ([210 => ['hnl', 'SuperSport HNL', 'Zagreb'], 315 => ['premijer-liga-bih', 'Premijer liga BiH', 'Sarajevo']] as $id => [$slug, $name, $city]) {
            $league = $leagues->get($id);
            $season = $league ? LeagueSeason::recentStart($league) : null;
            $sections[] = [
                'slug' => $slug, 'name' => $name, 'city' => $city,
                'round' => $season === null ? null : self::forSeason($league, $season, true),
            ];
        }

        return $sections;
    }

    public static function forSeason(League $league, ?int $season, bool $homepage = false, ?string $zone = null): ?array
    {
        if ($season === null) {
            return null;
        }

        $now = now();
        $fixtures = Fixture::where('league_id', $league->id)->where('season', $season)
            ->where('round', 'like', 'Regular Season - %')->orderBy('kick_off')->orderBy('id')->get()
            ->filter(fn (Fixture $fixture) => self::number($fixture) > 0);

        $started = $fixtures->filter(fn (Fixture $fixture) => $fixture->kick_off->lte($now)
            && in_array($fixture->status_short, ['NS', ...self::LIVE, ...FootballFixtureStatus::COMPLETED, 'INT', 'SUSP', 'ABD'], true))
            ->max(fn (Fixture $fixture) => self::number($fixture)) ?? 0;

        // A rearranged match in an earlier round does not displace the regular round.
        $ongoing = $fixtures->contains(fn (Fixture $fixture) => self::number($fixture) === $started
            && (in_array($fixture->status_short, self::LIVE, true)
                || ($fixture->status_short === 'NS' && $fixture->kick_off->lte($now)
                    && ! FootballFixtureStatus::isOverdue($fixture->status_short, $fixture->kick_off, $now))));
        $next = $fixtures->first(fn (Fixture $fixture) => self::number($fixture) >= $started
            && $fixture->status_short === 'NS' && $fixture->kick_off->gt($now));
        $round = ! $ongoing && $next ? self::number($next) : $started;
        if ($round === 0) {
            return null;
        }

        $showRound = ! $homepage || $ongoing || $next !== null;
        $matches = $fixtures->filter(fn (Fixture $fixture) => $showRound && self::number($fixture) === $round)
            ->loadMissing(['homeTeam', 'awayTeam', 'score']);
        $lastKickoff = $matches->last()?->kick_off;
        $includeEarlier = $homepage || in_array($zone, ['Europe/Ljubljana', 'Europe/Belgrade'], true);
        $rearranged = $fixtures->filter(fn (Fixture $fixture) => $includeEarlier && self::number($fixture) < $round
            && (in_array($fixture->status_short, self::LIVE, true)
                || ($fixture->status_short === 'NS' && ! FootballFixtureStatus::isOverdue('NS', $fixture->kick_off, $now)))
            && ((int) $league->api_league_id === 287 || ! $lastKickoff || $fixture->kick_off->lte($lastKickoff)))->loadMissing(['homeTeam', 'awayTeam', 'score']);
        $paths = MatchRoute::pathsFor($matches->concat($rearranged));
        $hnl = (int) $league->api_league_id === 210;
        $row = fn (Fixture $fixture) => self::row($league, $fixture,
            $hnl && $fixture->status_short === 'NS' ? route('match.detail', $fixture->id, false) : $paths[$fixture->id],
            $now, $zone ?? ($hnl ? MatchTime::ZONE : 'Europe/Sarajevo'));

        return [
            'localLabel' => match ($zone) {
                'Europe/Ljubljana' => 'Lokalno vrijeme u Sloveniji',
                'Europe/Belgrade' => 'Lokalno vrijeme u Srbiji',
                default => 'Lokalno vrijeme u Bosni i Hercegovini',
            },
            'number' => $round,
            'ids' => $matches->concat($rearranged)->pluck('id')->all(),
            'hasPending' => $rearranged->isNotEmpty() || $matches->contains(fn ($f) => $f->status_short === 'NS' && $f->kick_off->gt($now)),
            'matches' => $matches->map($row)->values()->all(),
            'rearranged' => $rearranged->map($row)->values()->all(),
        ];
    }

    public static function number(Fixture $fixture): int
    {
        return preg_match('/\ARegular Season - ([1-9]\d*)\z/', $fixture->round ?? '', $match) ? (int) $match[1] : 0;
    }

    private static function row(League $league, Fixture $fixture, string $path, CarbonInterface $now, string $zone): array
    {
        $status = $fixture->status_short;
        $live = in_array($status, self::LIVE, true);
        $finished = FootballFixtureStatus::isCompleted($status);
        $upcoming = $status === 'NS' && $fixture->kick_off->gt($now);
        $score = $fixture->score;
        $home = $live ? ($score?->goals_home ?? $score?->home_fulltime) : ($score?->home_fulltime ?? $score?->goals_home);
        $away = $live ? ($score?->goals_away ?? $score?->away_fulltime) : ($score?->away_fulltime ?? $score?->goals_away);

        return [
            'id' => $fixture->id,
            'match_url' => $path,
            'kick_off' => MatchTime::local($fixture->kick_off)->setTimezone($zone),
            'round' => self::number($fixture),
            'show_kickoff' => $finished || $live || $status === 'NS',
            'home' => CompetitionNames::side($fixture, 'home', $league),
            'away' => CompetitionNames::side($fixture, 'away', $league),
            'score' => ($finished || $live) && $home !== null && $away !== null ? "{$home}–{$away}" : null,
            'status' => match (true) {
                $live => 'U tijeku',
                $status === 'AWD' => 'Službeni rezultat',
                $finished => 'Završeno',
                $upcoming => 'Zakazano',
                $status === 'NS' => 'Rezultat još nije potvrđen',
                $status === 'PST' => 'Odgođeno',
                $status === 'CANC' => 'Otkazano',
                in_array($status, ['ABD', 'INT', 'SUSP'], true) => 'Prekinuto',
                default => 'Termin nije potvrđen',
            },
        ];
    }
}
