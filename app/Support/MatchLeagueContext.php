<?php

namespace App\Support;

use App\Models\Fixture;
use Illuminate\Support\Facades\Cache;

final class MatchLeagueContext
{
    public static function forFixture(Fixture $fixture, ?string $slug): ?array
    {
        if (!$slug || !in_array($slug, SitemapLeaguePolicy::SLUGS, true) || !$fixture->season || !$fixture->kick_off) {
            return null;
        }
        // Score updates can re-render a live match many times per minute. Only
        // reuse the secondary league panel. The score and events stay live.
        if (in_array($fixture->status_short, ScheduleRounds::LIVE, true)) {
            return Cache::remember('match-league:'.$fixture->id.':'.$fixture->kick_off->timestamp, 30,
                fn () => self::build($fixture, $slug));
        }
        return self::build($fixture, $slug);
    }

    private static function build(Fixture $fixture, string $slug): ?array
    {
        $now = now();
        $season = (int) $fixture->season;
        $latest = LeagueSeason::completedSeasons([$fixture->league_id], $now)->get($fixture->league_id);
        if ($season !== $latest) {
            return null;
        }
        $current = LeagueSeason::recentStart($fixture->league) === $season;
        $final = in_array($fixture->status_short, LeagueSeason::RESULTS, true) && $fixture->kick_off->lte($now);
        $upcoming = $fixture->status_short === 'NS' && $fixture->kick_off->gt($now);
        $scheduled = $upcoming || in_array($fixture->status_short, ScheduleRounds::LIVE, true)
            || (ReviewedFixtures::dateOnly($fixture) && MatchTime::local($fixture->kick_off)->toDateString() >= MatchTime::today()->toDateString());
        $round = null;
        if (filled($fixture->round) && ($final || ($current && $scheduled))) {
            $identity = ResultRounds::identity($fixture->round);
            $round = [
                'label' => $identity['label'],
                'url' => route('league.schedule', $slug).'?'.($final ? 'prikaz=rezultati&' : '').'kolo='.rawurlencode($identity['key']),
            ];
        }
        $context = [
            'league' => LeagueRoute::title($slug, $fixture->league->name),
            'season' => LeagueSeason::format($season),
            'round' => $round,
            'summary' => self::summary($fixture, $final, $upcoming),
            'sides' => [],
        ];
        if (!$current) {
            return $context;
        }

        $standings = ClubLeagueContext::standings($fixture->league, $season);
        $teams = ['home' => $fixture->homeTeam, 'away' => $fixture->awayTeam];
        $scorers = $season === ScorerBoards::season()
            ? ClubLeagueContext::scorersByClub($slug, $season, array_column($teams, 'name')) : collect();
        $ids = [];
        foreach ($teams as $side => $team) {
            $games = Fixture::where('league_id', $fixture->league_id)->where('season', $season)
                ->where(fn ($q) => $q->where('home_team_id', $team->id)->orWhere('away_team_id', $team->id));
            $recent = (clone $games)->whereIn('status_short', LeagueSeason::RESULTS)->where('kick_off', '<=', $now)
                ->whereHas('score', fn ($q) => $q->whereRaw('COALESCE(home_fulltime, goals_home) IS NOT NULL')
                    ->whereRaw('COALESCE(away_fulltime, goals_away) IS NOT NULL'))
                ->orderByDesc('kick_off')->orderByDesc('id')->limit(5)->pluck('id')->all();
            $next = $games->where('status_short', 'NS')->where('kick_off', '>', $now)
                ->where('id', '!=', $fixture->id)->orderBy('kick_off')->orderBy('id')->value('id');
            $ids[$side] = compact('recent', 'next');
        }
        // Resolve all match links once, including numeric fallbacks for slug collisions.
        $games = Fixture::with(['homeTeam', 'awayTeam', 'score'])->whereKey(collect($ids)->flatten()->filter()->unique()->all())->get()->keyBy('id');
        $paths = MatchRoute::pathsFor($games);
        $links = $games->map(function (Fixture $game) use ($fixture, $paths) {
            $score = $game->score;
            return [
                'url' => $paths->get($game->id),
                'date' => MatchTime::local($game->kick_off)->format($game->status_short === 'NS' ? 'd.m.Y. H:i' : 'd.m.Y.'),
                'home' => CompetitionNames::side($game, 'home', $fixture->league),
                'away' => CompetitionNames::side($game, 'away', $fixture->league),
                'homeId' => (int) $game->home_team_id,
                'a' => $score?->home_fulltime ?? $score?->goals_home,
                'b' => $score?->away_fulltime ?? $score?->goals_away,
                'status' => $game->status_short,
            ];
        });
        foreach ($teams as $side => $team) {
            $standing = $standings->get($team->id);
            $rows = $scorers->get($team->name, collect())->take(3)->all();
            $recent = collect($ids[$side]['recent'])->map(fn ($id) => $links->get($id))->filter()
                ->map(function ($game) use ($team) {
                    if (in_array($game['status'], ['AET', 'PEN'], true)) {
                        return $game + ['outcome' => $game['status'] === 'PEN' ? 'Jedanaesterci' : 'Produžeci'];
                    }
                    $margin = ($game['a'] - $game['b']) * ($game['homeId'] === (int) $team->id ? 1 : -1);
                    return $game + ['outcome' => $margin > 0 ? 'Pobjeda' : ($margin < 0 ? 'Poraz' : 'Remi')];
                })->all();
            $next = $links->get($ids[$side]['next']);
            if (!$standing && !$rows && !$recent && !$next) {
                continue;
            }
            $context['sides'][$side] = [
                'name' => CompetitionNames::side($fixture, $side),
                'standing' => $standing?->only(['rank', 'played', 'points']),
                'scorers' => $rows,
                'recent' => $recent,
                'next' => $next,
            ];
        }
        return $context;
    }

    private static function summary(Fixture $fixture, bool $final, bool $upcoming): ?string
    {
        $home = CompetitionNames::side($fixture, 'home');
        $away = CompetitionNames::side($fixture, 'away');
        $local = MatchTime::local($fixture->kick_off);
        if ($upcoming) {
            return "$home i $away igraju ".$local->format('d.m.Y.').' u '.$local->format('H:i').' po zagrebačkom vremenu.';
        }
        $a = $fixture->score?->home_fulltime ?? $fixture->score?->goals_home;
        $b = $fixture->score?->away_fulltime ?? $fixture->score?->goals_away;
        if (!$final || $a === null || $b === null) {
            return null;
        }
        $date = $local->format('d.m.Y.');
        if ($fixture->status_short === 'AWD') {
            return "Službeni rezultat utakmice $home – $away od $date iznosi {$a}–{$b}.";
        }
        if ($fixture->status_short !== 'FT') {
            return null;
        }
        $half = $fixture->score;
        $interval = $half->home_halftime !== null && $half->away_halftime !== null
            ? " Na poluvremenu je bilo {$half->home_halftime}–{$half->away_halftime}." : '';
        return "Utakmica $home – $away završila je $date rezultatom {$a}–{$b}.".$interval;
    }
}
