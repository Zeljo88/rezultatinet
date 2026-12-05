<?php

namespace App\Services\ApiFootball;

use App\Contracts\ApiFootballQuotaStore;
use App\Exceptions\ApiFootballBlocked;
use App\Exceptions\ApiFootballLocalAttemptLimitReached;
use App\Exceptions\ApiFootballProviderResponseException;
use App\Exceptions\ApiFootballRetryableFailure;
use App\Support\ApiFootballBlockReason;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ApiFootballGateway
{
    public function __construct(private readonly ApiFootballQuotaStore $quota) {}

    public function get(
        string $path,
        array $query,
        string $endpointClass,
        string $caller,
        ?callable $claimAttempt = null,
        ?callable $validateEnvelope = null,
        bool $hnlDaily = false,
        ?callable $beforePhysical = null,
    ): array {
        if ($hnlDaily && ($path !== '/standings' || $query !== ['league' => 210, 'season' => 2026] || $caller !== 'HnlStandingsRefresh' || $endpointClass !== 'standings' || $claimAttempt === null || $validateEnvelope === null || $beforePhysical === null)) {
            throw new \RuntimeException('hnl_daily_gateway_contract');
        }
        if (! in_array('football', config('api_football.enabled_sports', []), true)) {
            throw new ApiFootballBlocked(
                'Football provider is not allowlisted.',
                ApiFootballBlockReason::SportDisabled,
            );
        }

        $dailyUtcSlot = now('UTC')->format('Y-m-d');
        $dailyPhysical = 0;
        $recovery = $caller === 'LeagueFixtureRecovery';
        $maxAttempts = ($hnlDaily || $recovery) ? 1 : min(2, max(1, (int) config('api_football.max_attempts', 2)));
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            if ($claimAttempt !== null && ! $claimAttempt()) {
                throw new ApiFootballLocalAttemptLimitReached;
            }

            try {
                $reservation = $this->quota->reserve($endpointClass, $caller);
            } catch (Throwable $e) {
                throw new ApiFootballBlocked(
                    'API-Football quota state unavailable; request denied.',
                    ApiFootballBlockReason::AccountingUnavailable,
                    $e,
                );
            }
            if (! ($reservation['allowed'] ?? false)) {
                $this->limitedLog('blocked:'.$endpointClass.':'.($reservation['reason'] ?? 'unknown'), 'warning', 'API-Football request blocked', [
                    'endpoint_class' => $endpointClass, 'caller' => $caller, 'reason' => $reservation['reason'] ?? 'unknown',
                ]);
                $reason = (string) ($reservation['reason'] ?? 'quota_unknown');

                throw new ApiFootballBlocked(
                    'API-Football request blocked: '.$reason,
                    $this->blockReason($reason, $endpointClass),
                );
            }

            $started = microtime(true);
            try {
                $response = Http::baseUrl((string) config('api_football.base_url'))
                    ->withHeaders([
                        'x-apisports-key' => (string) config('services.api_football.key'),
                    ])
                    ->withOptions($hnlDaily ? [
                        'allow_redirects' => false,
                        'on_headers' => static function ($r) {
                            $n = $r->getHeaderLine('Content-Length');
                            if ($n !== '' && (! ctype_digit($n) || (int) $n > 131072)) {
                                throw new \RuntimeException('hnl_body_bound');
                            }
                        },
                        'progress' => static function ($total, $downloaded) {
                            if ($downloaded > 131072) {
                                throw new \RuntimeException('hnl_body_bound');
                            }
                        },
                    ] : ($recovery || $caller === 'StaleFixtureReconciliation' || $endpointClass === 'scorers' ? ['allow_redirects' => false] : []))
                    ->withRequestMiddleware(function ($request) use ($hnlDaily, $dailyUtcSlot, &$dailyPhysical, $beforePhysical) {
                        if ($hnlDaily) {
                            $beforePhysical();
                        }
                        if ($hnlDaily && (++$dailyPhysical !== 1 || now('UTC')->format('Y-m-d') !== $dailyUtcSlot)) {
                            throw new \RuntimeException('hnl_physical_slot_guard');
                        }

                        return $request;
                    })
                    ->acceptJson()
                    ->timeout($hnlDaily ? 15 : (int) config('api_football.timeout', 15))
                    ->get($path, $query);
            } catch (ConnectionException $e) {
                $this->recordAttempt($endpointClass, $caller, 'network', 'transient_error', $attempt, $started);
                if ($attempt < $maxAttempts) {
                    $this->backoff($attempt);

                    continue;
                }

                if ($claimAttempt !== null) {
                    throw new ApiFootballRetryableFailure('API-Football connection attempts exhausted.', 0, $e);
                }

                return [];
            } catch (Throwable $e) {
                $this->recordAttempt($endpointClass, $caller, 'exception', 'failed', $attempt, $started);

                if ($claimAttempt !== null) {
                    throw new ApiFootballRetryableFailure('API-Football transport failed.', 0, $e);
                }

                return [];
            }

            $status = $response->status();
            if ($status === 429) {
                $until = $this->retryUntil($response);
                $this->quota->openCircuit($until, 'provider_429');
                $this->recordAttempt($endpointClass, $caller, 429, 'rate_limited', $attempt, $started);
                $this->limitedLog('429', 'critical', 'API-Football rate limited; circuit opened', [
                    'endpoint_class' => $endpointClass, 'caller' => $caller, 'circuit_until' => gmdate(DATE_ATOM, $until),
                ]);

                if ($claimAttempt !== null) {
                    throw new ApiFootballBlocked(
                        'API-Football provider rate limited the request.',
                        ApiFootballBlockReason::ProviderRateLimited,
                    );
                }

                return [];
            }

            if ($hnlDaily && (strlen($response->body()) > 131072 || $status !== 200) && $status < 400) {
                $this->recordAttempt($endpointClass, $caller, $status, 'hnl_invalid_response', $attempt, $started);
                throw new ApiFootballProviderResponseException('hnl_invalid_response');
            }
            if ($response->successful()) {
                try {
                    $envelope = $response->json();
                } catch (Throwable) {
                    $envelope = null;
                }

                $classification = $this->invalidEnvelopeClassification($envelope);
                if ($classification === null && $caller === 'StaleFixtureReconciliation'
                    && ((! isset($envelope['errors']) || $envelope['errors'] !== [])
                        || ! isset($envelope['results']) || ! is_int($envelope['results'])
                        || $envelope['results'] !== count($envelope['response'])
                        || ! isset($envelope['paging']) || ($envelope['paging']['current'] ?? null) !== 1
                        || ($envelope['paging']['total'] ?? null) !== 1)) {
                    $classification = 'malformed_single_fixture_envelope';
                }
                if ($classification !== null) {
                    $this->recordAttempt($endpointClass, $caller, $status, $classification, $attempt, $started);

                    if ($claimAttempt !== null) {
                        throw new ApiFootballProviderResponseException($classification);
                    }

                    return [];
                }

                if ($validateEnvelope !== null) {
                    try {
                        $validateEnvelope($envelope);
                    } catch (Throwable $e) {
                        $this->recordAttempt($endpointClass, $caller, $status, 'strict_validation_failed', $attempt, $started);
                        throw $e;
                    }
                }
                $this->recordAttempt($endpointClass, $caller, $status, 'success', $attempt, $started);

                return $envelope['response'];
            }

            if ($status >= 500 && $attempt < $maxAttempts) {
                $this->recordAttempt($endpointClass, $caller, $status, 'transient_error', $attempt, $started);
                $this->backoff($attempt);

                continue;
            }

            $this->recordAttempt($endpointClass, $caller, $status, $status >= 500 ? 'transient_exhausted' : 'client_error', $attempt, $started);

            if ($caller === 'StaleFixtureReconciliation' && $status < 500) {
                throw new ApiFootballProviderResponseException('stale_client_or_redirect_response');
            }

            if ($status >= 500 && $claimAttempt !== null) {
                throw new ApiFootballRetryableFailure("API-Football returned retryable status {$status}.");
            }

            return [];
        }

        return [];
    }

    private function invalidEnvelopeClassification(mixed $envelope): ?string
    {
        if (! is_array($envelope) || array_is_list($envelope)) {
            return 'malformed_envelope';
        }

        if (array_key_exists('errors', $envelope)) {
            if (! is_array($envelope['errors'])) {
                return 'malformed_envelope';
            }
            if ($envelope['errors'] !== []) {
                return 'provider_error';
            }
        }

        if (! array_key_exists('response', $envelope)
            || ! is_array($envelope['response'])
            || ! array_is_list($envelope['response'])) {
            return 'malformed_envelope';
        }

        return null;
    }

    private function blockReason(string $reason, string $endpointClass): ApiFootballBlockReason
    {
        return match ($reason) {
            'class_hard_stop' => $endpointClass === 'calendar'
                ? ApiFootballBlockReason::CalendarBudget
                : ApiFootballBlockReason::FixtureRepairBudget,
            'global_hard_stop' => ApiFootballBlockReason::GlobalQuota,
            'circuit' => ApiFootballBlockReason::Circuit,
            default => ApiFootballBlockReason::OtherQuota,
        };
    }

    private function recordAttempt(string $class, string $caller, int|string $status, string $outcome, int $attempt, float $started): void
    {
        $this->quota->record($class, $caller, $status, $outcome);
        Log::channel('api_football')->info('provider_attempt', [
            'endpoint_class' => $class, 'caller' => $caller, 'attempt' => $attempt, 'status' => $status,
            'outcome' => $outcome, 'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }

    private function retryUntil(Response $response): int
    {
        $now = time();
        $retryAfter = trim((string) $response->header('Retry-After', ''));
        if (ctype_digit($retryAfter)) {
            return $now + max(60, min((int) $retryAfter, 86400));
        }
        if ($retryAfter !== '' && ($parsed = strtotime($retryAfter)) !== false && $parsed > $now) {
            return min($parsed, $now + 86400);
        }

        foreach (['x-ratelimit-requests-reset', 'x-ratelimit-reset'] as $header) {
            $value = trim((string) $response->header($header, ''));
            if (ctype_digit($value)) {
                $number = (int) $value;

                return $number > $now ? min($number, $now + 86400) : $now + max(60, min($number, 86400));
            }
        }

        return $now + 900;
    }

    private function backoff(int $attempt): void
    {
        $base = max(0, (int) config('api_football.retry_base_ms', 250));
        if ($base === 0) {
            return;
        }
        usleep(($base * (2 ** ($attempt - 1)) + random_int(0, $base)) * 1000);
    }

    private function limitedLog(string $key, string $level, string $message, array $context): void
    {
        try {
            if (! Cache::store('redis')->add('api-football:log:'.sha1($key), 1, 300)) {
                return;
            }
        } catch (Throwable) {
            // Continue with one safe log when rate-limit cache is unavailable.
        }
        Log::channel('api_football')->log($level, $message, $context);
    }
}
