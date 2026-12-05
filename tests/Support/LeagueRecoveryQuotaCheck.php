<?php

// Optional integration check. In an isolated test container sharing only a disposable
// Redis server's loopback, run APP_ENV=testing php tests/Support/LeagueRecoveryQuotaCheck.php.
// No provider requests, global Redis flushes or additional CI dependencies.
use App\Services\ApiFootball\RedisApiFootballQuotaStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Redis\RedisManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
if (getenv('APP_ENV') !== 'testing') {
    throw new RuntimeException('Use a disposable local test environment.');
}
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$prefix = $argv[1] ?? bin2hex(random_bytes(12));
if (!preg_match('/^[a-f0-9]{24}$/D', $prefix)) {
    throw new RuntimeException('Invalid test namespace.');
}
Redis::swap(new RedisManager($app, 'predis', [
    'options' => ['prefix' => 'recovery-test:'.$prefix.':'],
    'cache' => ['host' => '127.0.0.1', 'port' => 6379],
]));
config(['api_football.budgets.fixture_repair' => 500, 'api_football.thresholds.warn' => 5250]);
Carbon::setTestNow('2026-12-05 10:00:00 UTC');
$db = Redis::connection('cache');
$store = new RedisApiFootballQuotaStore();
$reserve = fn ($caller = 'LeagueFixtureRecovery') => $store->reserve('fixture_repair', $caller);
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$wait = static function (callable $ready): void {
    $deadline = microtime(true) + 20;
    while (!$ready()) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Redis worker barrier timed out.');
        }
        usleep(10000);
    }
};
if (isset($argv[1])) {
    $db->incr('ready');
    $wait(fn () => $db->get('go') === '1');
    $allowed = 0;
    for ($i = 0; $i < 10; $i++) {
        $result = $reserve();
        if ($result['allowed']) {
            $allowed++;
        } else {
            $check($result['reason'] === 'recovery_daily_limit', 'Unexpected concurrent denial');
        }
    }
    echo $allowed;
    exit;
}

$workers = [];
for ($i = 0; $i < 8; $i++) {
    $worker = new Process([PHP_BINARY, __FILE__, $prefix]);
    $worker->start();
    $workers[] = $worker;
}
$wait(fn () => (int) $db->get('ready') === count($workers));
$db->expire('ready', 60);
$db->setex('go', 60, '1');
$allowed = 0;
foreach ($workers as $worker) {
    $check($worker->wait() === 0, $worker->getErrorOutput());
    $allowed += (int) $worker->getOutput();
}
$check($allowed === 20, 'Expected exactly 20 accepted requests out of 80');
$key = fn ($group) => 'api-football:quota:'.$group.':'.now('UTC')->toDateString();
$charged = function (int $global, int $class, int $caller) use ($db, $key, $check): void {
    $check((int) $db->get($key('global')) === $global, 'Global accounting mismatch');
    $check((int) $db->hget($key('classes'), 'fixture_repair') === $class, 'Class accounting mismatch');
    $check((int) $db->hget($key('callers'), 'fixture_repair|LeagueFixtureRecovery') === $caller, 'Caller accounting mismatch');
    $check($db->ttl($key('callers')) > 0, 'Missing quota expiry');
};
$charged(20, 20, 20);
Carbon::setTestNow('2026-12-06 10:00:00 UTC');
$db->set($key('global'), 399);
$db->hset($key('classes'), 'fixture_repair', 399);
$check($reserve()['allowed'], 'Recovery should reach 400 shared repairs on a fresh UTC day');
$check($reserve()['reason'] === 'recovery_repair_headroom', 'Recovery used reserved finalizer capacity');
$charged(400, 400, 1);
for ($i = 0; $i < 100; $i++) {
    $check($reserve('FinalizeFinishedFixtures')['allowed'], 'Finalizer lost reserved capacity');
}
$check($reserve('FinalizeFinishedFixtures')['reason'] === 'class_hard_stop', 'Shared repair cap exceeded');
$charged(500, 500, 1);
Carbon::setTestNow('2026-12-07 10:00:00 UTC');
$db->set($key('global'), 5249);
$check($reserve()['allowed'], 'Expected one recovery below the warning threshold');
$check($reserve()['reason'] === 'recovery_warning_headroom', 'Recovery continued at the global warning threshold');
$check($reserve('FinalizeFinishedFixtures')['allowed'], 'Warning incorrectly shed finalization');
$charged(5251, 2, 1);
echo "PASS: 20/80 concurrent, UTC rollover, 400/500 repair headroom, 5250 warning, exact counters and expiry.\n";
