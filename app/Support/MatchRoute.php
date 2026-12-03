<?php

namespace App\Support;

use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MatchRoute
{
    private const LEGACY_TEAM_LOOKUP_SQL = "LOWER(REPLACE(REPLACE(name, ' ', '-'), '.', ''))";

    public static function slugFor(Fixture $fixture): ?string
    {
        $homeSlug = self::teamSlug($fixture->homeTeam);
        $awaySlug = self::teamSlug($fixture->awayTeam);
        $date = $fixture->kick_off?->format('d-m-Y');

        if (!$homeSlug || !$awaySlug || !$date) {
            return null;
        }

        return "{$homeSlug}-vs-{$awaySlug}-{$date}";
    }

    public static function resolve(string $slug): ?Fixture
    {
        // Published before FSS moved these matches. Resolve by identity even if the date changes again.
        $rescheduled = [
            'borac-cacak-vs-dubocica-29-11-2026' => 1554232,
            'graficar-vs-naftagas-28-11-2026' => 1554233,
        ];
        if (isset($rescheduled[$slug])) {
            return Fixture::with(['homeTeam', 'awayTeam', 'score', 'league', 'events'])
                ->where('api_fixture_id', $rescheduled[$slug])->where('season', 2026)
                ->whereHas('league', fn ($query) => $query->where('api_league_id', 287))
                ->first();
        }

        $parts = self::parse($slug);

        if (!$parts) {
            return null;
        }

        $homeTeam = self::resolveTeam($parts['home']);
        $awayTeam = self::resolveTeam($parts['away']);

        if (!$homeTeam || !$awayTeam) {
            return null;
        }

        return Fixture::with(['homeTeam', 'awayTeam', 'score', 'league', 'events'])
            ->where('home_team_id', $homeTeam->id)
            ->where('away_team_id', $awayTeam->id)
            ->whereDate('kick_off', $parts['date'])
            ->orderBy('id')
            ->first();
    }

    /** @return Collection<int, string> Verified descriptive slugs keyed by fixture ID. */
    public static function canonicalSlugs(Collection $fixtures): Collection
    {
        $slugs = collect();
        $parts = [];
        $candidates = [];
        foreach ($fixtures as $fixture) {
            $slug = self::slugFor($fixture);
            $pair = $slug === null ? null : self::parse($slug);
            if ($pair !== null) {
                $parts[$fixture->id] = $pair;
                $slugs->put($fixture->id, $slug);
                $candidates[] = $pair['home'];
                $candidates[] = $pair['away'];
            }
        }

        if ($slugs->isEmpty()) {
            return $slugs;
        }

        // Stored team slugs take precedence over the legacy name lookup, as in resolveTeam.
        // Keep ambiguous keys in the first result so they cannot fall through to a name match.
        $keys = array_unique($candidates);
        $teams = self::teamMatches($keys, 'slug');
        $teams += self::teamMatches(array_diff($keys, array_keys($teams)), self::LEGACY_TEAM_LOOKUP_SQL);

        // Check the entire database, including fixtures outside the caller's date or league filter.
        $duplicates = DB::table('fixtures as f')
            ->whereIntegerInRaw('f.id', $slugs->keys())
            ->whereExists(function ($query) {
                $query->selectRaw('1')->from('fixtures as other')
                    ->whereColumn('other.home_team_id', 'f.home_team_id')
                    ->whereColumn('other.away_team_id', 'f.away_team_id')
                    ->whereColumn('other.id', '<>', 'f.id')
                    ->whereRaw('DATE(other.kick_off) = DATE(f.kick_off)');
            })->pluck('f.id')->flip();

        foreach ($fixtures as $fixture) {
            $pair = $parts[$fixture->id] ?? null;
            if ($pair && (($teams[$pair['home']] ?? null) !== (int) $fixture->home_team_id
                || ($teams[$pair['away']] ?? null) !== (int) $fixture->away_team_id
                || $duplicates->has($fixture->id))) {
                $slugs->forget($fixture->id);
            }
        }

        return $slugs;
    }

    /** Match keys using the same database collation as the route. A null ID denotes ambiguity. */
    private static function teamMatches(array $keys, string $column): array
    {
        $ids = [];
        foreach (array_chunk($keys, 250) as $chunk) {
            $inputs = implode(' UNION ALL ', array_fill(0, count($chunk), 'SELECT ? AS route_key'));
            $matches = DB::select(
                "SELECT input.route_key, MIN(teams.id) AS team_id, COUNT(*) AS hits
                 FROM ($inputs) AS input JOIN teams ON $column = input.route_key
                 GROUP BY input.route_key",
                $chunk
            );
            foreach ($matches as $match) {
                $ids[$match->route_key] = (int) $match->hits === 1 ? (int) $match->team_id : null;
            }
        }

        return $ids;
    }

    /** @return Collection<int, string> Public paths keyed by fixture ID, including numeric fallbacks. */
    public static function pathsFor(Collection $fixtures): Collection
    {
        $slugs = self::canonicalSlugs($fixtures);

        return $fixtures->mapWithKeys(fn (Fixture $f) => [$f->id => '/utakmica/'.$slugs->get($f->id, $f->id)]);
    }

    public static function filterRoutableSitemapFixtures(Collection $fixtures): Collection
    {
        $slugs = self::canonicalSlugs($fixtures);

        return $fixtures->filter(fn (Fixture $fixture) => $slugs->has($fixture->id))->values();
    }

    private static function resolveTeam(string $slug): ?Team
    {
        return Team::query()
            ->where('slug', $slug)
            ->orderBy('id')
            ->first()
            ?? Team::query()
                ->whereRaw(self::LEGACY_TEAM_LOOKUP_SQL . ' = ?', [$slug])
                ->orderBy('id')
                ->first();
    }

    /** @return array{home: string, away: string, date: string}|null */
    private static function parse(string $slug): ?array
    {
        if (!preg_match('/^([a-z0-9-]+)-vs-([a-z0-9-]+)-(\d{2})-(\d{2})-(\d{4})$/D', $slug, $matches)) {
            return null;
        }

        $date = "{$matches[5]}-{$matches[4]}-{$matches[3]}";

        if (!checkdate((int) $matches[4], (int) $matches[3], (int) $matches[5])) {
            return null;
        }

        return [
            'home' => $matches[1],
            'away' => $matches[2],
            'date' => $date,
        ];
    }

    private static function teamSlug(?Team $team): ?string
    {
        if (!$team) {
            return null;
        }

        return filled($team->slug)
            ? $team->slug
            : (Str::slug($team->name ?? '') ?: null);
    }
}
