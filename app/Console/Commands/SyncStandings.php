<?php

namespace App\Console\Commands;

use App\Models\League;
use App\Models\Standing;
use App\Models\Team;
use App\Services\ApiFootballService;
use App\Services\LeagueStandingsSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SyncStandings extends Command
{
    protected $signature = 'sync:standings {--league= : API league ID}';

    protected $description = 'Sync standings for leagues from API-Football';

    protected array $leagueIds = [210, 286, 315, 373, 316, 39, 140, 135, 78, 61, 2, 3, 848, 287, 211];

    private const ADDITIONAL_LEAGUES = [317, 355, 371, 664, 946];

    // Legacy manual imports only. Every scheduled competition uses a season-specific writer.
    protected array $seasons = [2025, 2024, 2026];

    public function handle(ApiFootballService $api, LeagueStandingsSync $seasonSync): int
    {
        $specificLeague = $this->option('league');
        $scheduled = config('api_football.expanded_standings') === true
            ? [...$this->leagueIds, ...self::ADDITIONAL_LEAGUES] : $this->leagueIds;
        $ids = $specificLeague ? [(int) $specificLeague] : $scheduled;
        $exitCode = self::SUCCESS;

        foreach ($ids as $apiLeagueId) {
            // HNL has its own daily claim, validation and archive checks.
            if ($apiLeagueId === 210) {
                $this->line('HNL is handled by hnl:standings-refresh.');

                continue;
            }

            $league = League::where('api_league_id', $apiLeagueId)->first();
            if (! $league) {
                $this->warn("League {$apiLeagueId} not found");

                continue;
            }

            if (isset(LeagueStandingsSync::CLUB_COUNTS[$apiLeagueId])) {
                try {
                    $season = $seasonSync->sync($apiLeagueId);
                    foreach (['league-page:v2', 'league-table', 'table-page'] as $reader) {
                        Cache::forget("standings:{$reader}:{$league->id}");
                    }
                    $this->info("{$league->name} standings verified for season {$season}.");
                } catch (\Throwable $e) {
                    report($e);
                    $this->error("{$league->name} standings refresh failed. See the application log for details.");
                    $exitCode = self::FAILURE;
                }
                continue;
            }

            $found = false;
            foreach ($this->seasons as $season) {
                $provider = $api->getStandings($apiLeagueId, $season, 'SyncStandings');
                $table = $provider[0]['league'] ?? [];
                $rows = $table['standings'][0] ?? [];
                if (empty($rows)) {
                    continue;
                }

                $found = true;
                if (! in_array($table['id'] ?? null, [$apiLeagueId, (string) $apiLeagueId], true)
                    || ! in_array($table['season'] ?? null, [$season, (string) $season], true)) {
                    $this->error("Standings competition or season did not match the request for {$league->name}.");
                    $exitCode = self::FAILURE;
                    break;
                }

                DB::transaction(fn () => $this->saveSeason($league, $season, $rows));
                $this->info("✓ {$league->name} (season {$season}): ".count($rows).' teams');
                break;
            }

            if (! $found) {
                $this->warn("No standings found for {$league->name}");
            }
        }

        return $exitCode;
    }

    private function saveSeason(League $league, int $season, array $rows): void
    {
        foreach ($rows as $row) {
            // Existing team identities and branding are shared by every season and competition.
            $team = Team::firstOrCreate(
                ['api_team_id' => $row['team']['id']],
                ['name' => $row['team']['name'], 'logo_url' => $row['team']['logo'] ?? null]
            );

            Standing::updateOrCreate(
                ['league_id' => $league->id, 'team_id' => $team->id, 'season' => $season],
                [
                    'rank' => $row['rank'],
                    'played' => $row['all']['played'],
                    'win' => $row['all']['win'],
                    'draw' => $row['all']['draw'],
                    'lose' => $row['all']['lose'],
                    'goals_for' => $row['all']['goals']['for'],
                    'goals_against' => $row['all']['goals']['against'],
                    'goal_diff' => $row['goalsDiff'],
                    'points' => $row['points'],
                    'form' => $row['form'] ?? null,
                    'description' => $row['description'] ?? null,
                    'home_played' => $row['home']['played'] ?? 0,
                    'home_win' => $row['home']['win'] ?? 0,
                    'home_draw' => $row['home']['draw'] ?? 0,
                    'home_lose' => $row['home']['lose'] ?? 0,
                    'home_goals_for' => $row['home']['goals']['for'] ?? 0,
                    'home_goals_against' => $row['home']['goals']['against'] ?? 0,
                    'away_played' => $row['away']['played'] ?? 0,
                    'away_win' => $row['away']['win'] ?? 0,
                    'away_draw' => $row['away']['draw'] ?? 0,
                    'away_lose' => $row['away']['lose'] ?? 0,
                    'away_goals_for' => $row['away']['goals']['for'] ?? 0,
                    'away_goals_against' => $row['away']['goals']['against'] ?? 0,
                ]
            );
        }
    }
}
