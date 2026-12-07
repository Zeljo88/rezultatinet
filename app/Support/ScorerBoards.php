<?php

namespace App\Support;

use App\Models\League;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

final class ScorerBoards
{
    public const ORIGINAL = ['hnl', 'premier-league', 'la-liga', 'bundesliga', 'serie-a',
        'ligue-1', 'champions-liga', 'europa-liga', 'superliga-srbija', 'premijer-liga-bih'];

    public const ADDITIONAL = ['prva-liga-srbija', 'first-nl-hrvatska', 'hnl-2',
        'prva-liga-fbih', 'prva-liga-rs', 'konferencijska-liga', 'snl',
        'prva-liga-crne-gore', 'superliga-kosova', 'prva-liga-makedonije'];

    public const SLUGS = [...self::ORIGINAL, ...self::ADDITIONAL];

    public const ENDPOINTS = ['goals' => 'topscorers', 'assists' => 'topassists'];

    private const BOARD_SIZE = 20;

    public static function isPartial(array $board): bool
    {
        return !empty($board['interim']) || count($board['rows']) < self::BOARD_SIZE;
    }

    public static function season(): int
    {
        $today = now('Europe/Zagreb');
        return $today->year - (int) ($today->month < 7);
    }

    public static function leagues(): array
    {
        $leagues = League::whereIn('api_league_id', array_map(LeagueRoute::id(...), self::SLUGS))
            ->get()->keyBy('api_league_id');
        $result = [];
        foreach (self::SLUGS as $slug) {
            $league = $leagues->get(LeagueRoute::id($slug));
            if ($league && LeagueRoute::slugFor($league) === $slug) {
                $result[$slug] = $league;
            }
        }
        return $result;
    }

    public static function overview(int $year): array
    {
        $leagues = [];
        foreach (self::leagues() as $slug => $league) {
            $boards = array_filter([
                'goals' => self::displayGoals($slug, $year),
                'assists' => self::read($slug, $year, 'assists'),
            ]);
            if ($boards) {
                $leagues[$slug] = ['name' => LeagueRoute::title($slug, $league->name), 'boards' => $boards];
            }
        }
        return $leagues;
    }

    public static function displayGoals(string $slug, int $season): ?array
    {
        $board = self::read($slug, $season);
        return $board && $slug === 'hnl' ? HnlScorerUpdates::apply($board, $season) : $board;
    }

    public static function path(string $file): string
    {
        return Storage::disk('local')->path('scorer-boards/'.$file);
    }

    public static function read(string $slug, ?int $season, string $metric = 'goals'): ?array
    {
        if (!$season || !in_array($slug, self::SLUGS, true) || !isset(self::ENDPOINTS[$metric])) {
            return null;
        }
        $path = self::path("$season/$slug-$metric.json");
        if (!is_file($path)) {
            return null;
        }
        $board = json_decode(File::get($path), true);
        return !empty($board['rows']) && isset($board['fetched']) ? $board : null;
    }

    // Publish a complete response atomically. Never merge a truncated ranking into
    // a historic season or change a player's club in another competition.
    public static function publish(string $slug, int $season, string $metric, array $items): bool
    {
        $id = LeagueRoute::id($slug);
        if (!$items || count($items) > self::BOARD_SIZE || !in_array($slug, self::SLUGS, true) || !isset(self::ENDPOINTS[$metric])) {
            return false;
        }
        $rows = [];
        $seen = [];
        $last = null;
        foreach ($items as $item) {
            $player = $item['player'] ?? [];
            $key = $player['id'] ?? null;
            $name = $player['name'] ?? null;
            $stats = collect($item['statistics'] ?? [])->filter(static fn ($stat) =>
                ($stat['league']['id'] ?? null) === $id && (string) ($stat['league']['season'] ?? '') === (string) $season
            )->values();
            if (!is_int($key) || $key <= 0 || isset($seen[$key]) || !is_string($name) || !trim($name)
                || $stats->count() !== 1) {
                return false;
            }
            $seen[$key] = true;
            $stat = $stats[0] ?? [];
            $club = $stat['team']['name'] ?? null;
            $value = $stat['goals'][$metric === 'goals' ? 'total' : 'assists'] ?? null;
            if (!is_string($club) || !trim($club) || !is_int($value) || $value < 0
                || ($last !== null && $value > $last)) {
                return false;
            }
            if ($last !== $value) {
                $rank = count($rows) + 1;
            }
            $last = $value;
            if ($value > 0) {
                $rows[] = compact('rank', 'name', 'club', 'value');
                if ($slug === 'hnl' && $metric === 'goals' && is_string($player['firstname'] ?? null)
                    && is_string($player['lastname'] ?? null)) {
                    $rows[array_key_last($rows)]['fullName'] = trim($player['firstname'].' '.$player['lastname']);
                }
            }
        }
        if (!$rows || count($rows) < count(self::read($slug, $season, $metric)['rows'] ?? [])) {
            return false;
        }
        $path = self::path("$season/$slug-$metric.json");
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, json_encode(['fetched' => now('UTC')->toIso8601String(), 'rows' => $rows], JSON_THROW_ON_ERROR), 0644);
        return true;
    }
}
