<?php

namespace App\Console\Commands;

use App\Services\HnlDailyRefresh;
use Illuminate\Console\Command;

final class RefreshHnlDaily extends Command
{
    protected $signature = 'hnl:standings-refresh {--status} {--execute}
        {--saved-response= : Import a previously captured local response}
        {--sha256= : Expected digest of that response}';

    protected $description = 'Show HNL refresh status or validate and publish the daily standings';

    public function handle(HnlDailyRefresh $refresh): int
    {
        try {
            $saved = null;
            if ($this->option('saved-response') !== null || $this->option('sha256') !== null) {
                $path = realpath((string) $this->option('saved-response'));
                if (! $this->option('execute') || ! $path || ! is_file($path) || filesize($path) > 131072) {
                    throw new \InvalidArgumentException('Expected a local saved standings response.');
                }
                $raw = file_get_contents($path);
                if ($raw === false || ! hash_equals((string) $this->option('sha256'), hash('sha256', $raw))) {
                    throw new \InvalidArgumentException('Saved standings checksum mismatch.');
                }
                $saved = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($saved)) {
                    throw new \InvalidArgumentException('Invalid saved standings response.');
                }
            }
            $result = $this->option('execute') ? $refresh->run($saved) : $refresh->status();
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return in_array($result['outcome'] ?? 'status', ['status', 'committed', 'slot_consumed'], true) ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable) {
            $this->error('HNL daily unavailable or admission refused; inspect durable ledger and reviewed policy.');

            return self::FAILURE;
        }
    }
}
