<?php

namespace App\Console\Commands;

use App\Exceptions\ApiFootballBlocked;
use App\Exceptions\ApiFootballLocalAttemptLimitReached;
use App\Services\ApiFootball\ApiFootballGateway;
use App\Support\LeagueRoute;
use App\Support\ScorerBoards;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;

class SyncTopScorers extends Command
{
    protected $signature = 'sync:top-scorers';
    protected $description = 'Refresh current football rankings at most once per 72 hours';

    public function handle(ApiFootballGateway $gateway): int
    {
        $limit = min(40, (int) config('api_football.budgets.scorers'));
        if ($limit <= 0) {
            $this->info('Scorer budget disabled.');
            return self::SUCCESS;
        }
        return Cache::lock('sync-top-scorers', 1800)->get(function () use ($gateway, $limit) {
            // Preserve the existing deadline. Adding coverage must not refetch the first ten.
            $leagues = ScorerBoards::leagues();
            $status = self::SUCCESS;
            foreach ([
                ['next-run', ScorerBoards::ORIGINAL, min(20, $limit)],
                ['next-run-additional', ScorerBoards::ADDITIONAL, $limit - 20],
            ] as [$file, $slugs, $budget]) {
                $group = array_intersect_key($leagues, array_flip($slugs));
                if ($budget > 0 && $group && $this->refresh($gateway, $group, $budget, $file) !== self::SUCCESS) {
                    $status = self::FAILURE;
                }
            }
            return $status;
        }) ?: self::SUCCESS;
    }

    private function refresh(ApiFootballGateway $gateway, array $leagues, int $limit, string $file): int
    {
        $stamp = ScorerBoards::path($file);
        $now = now('UTC')->startOfMinute();
        if (is_file($stamp)) {
            $next = File::get($stamp);
            if (!ctype_digit($next)) {
                throw new \RuntimeException('Invalid scorer refresh timestamp');
            }
            if ($now->timestamp < (int) $next) {
                return self::SUCCESS;
            }
        }
        File::ensureDirectoryExists(dirname($stamp));
        File::replace($stamp, (string) $now->copy()->addHours(72)->timestamp, 0644);
        $remaining = $limit;
        $claim = static function () use (&$remaining, $limit): bool {
            if ($remaining <= 0) {
                return false;
            }
            if ($remaining < $limit) {
                Sleep::for(3)->seconds();
            }
            $remaining--;
            return true;
        };
        $season = ScorerBoards::season();
        $saved = 0;
        // Give goals priority if retries consume the last available requests.
        foreach (ScorerBoards::ENDPOINTS as $metric => $endpoint) {
            foreach ($leagues as $slug => $league) {
                $id = LeagueRoute::id($slug);
                try {
                    $items = $gateway->get('/players/'.$endpoint, ['league' => $id, 'season' => $season],
                        'scorers', 'SyncTopScorers', $claim, static function (array $data) use ($id, $season) {
                            if (($data['results'] ?? null) !== count($data['response'])
                                || (string) ($data['parameters']['league'] ?? '') !== (string) $id
                                || (string) ($data['parameters']['season'] ?? '') !== (string) $season) {
                                throw new \UnexpectedValueException('Mismatched scorer response');
                            }
                        });
                    if (ScorerBoards::publish($slug, $season, $metric, $items)) {
                        $this->info("$slug $metric ".count($items));
                        $saved++;
                    } else {
                        if ($items) {
                            // Retain only the last rejected ranking for review without another paid request.
                            $review = ScorerBoards::path("review/$season-$slug-$metric.json");
                            File::ensureDirectoryExists(dirname($review), 0700);
                            File::replace($review, json_encode($items, JSON_THROW_ON_ERROR), 0600);
                        }
                        $this->warn("$slug $metric unavailable or invalid, previous data retained");
                    }
                } catch (\UnexpectedValueException $e) {
                    $this->warn("$slug $metric mismatched response, previous data retained");
                } catch (ApiFootballBlocked|ApiFootballLocalAttemptLimitReached $e) {
                    $this->warn('Stopped by provider or request limit. Saved '.$saved);
                    return self::FAILURE;
                }
            }
        }
        $this->info("Saved $saved rankings. Attempts reserved ".($limit - $remaining));
        return $saved ? self::SUCCESS : self::FAILURE;
    }
}
