<?php

use App\Jobs\FetchLiveFixtures;
use App\Jobs\FinalizeFinishedFixtures;
use App\Jobs\FixZombieFixtures;
use Illuminate\Support\Facades\Schedule;

// Compare published pages outside visitor requests. No football provider calls.
Schedule::command('sitemap:observe')->cron('12 */4 * * *')->timezone('UTC')
    ->environments('production')->withoutOverlapping(90)->runInBackground();

// Calendar recurrence requires the provider gate AND an explicit window flag.
// All window flags default off. All windows and dates are UTC.
if (config('api_football.calendar.enabled', false)) {
    if (config('api_football.calendar.schedule.near', false)) {
        // D+0 and D+1 at 00:00, 06:00, 12:00 and 18:00 UTC: 8 logical calls/day.
        Schedule::command('sync:fixture-calendar --window=near')
            ->cron('0 */6 * * *')
            ->timezone('UTC')
            ->name('fixture-calendar-near')
            ->withoutOverlapping(180);
    }

    if (config('api_football.calendar.schedule.week', false) || config('api_football.calendar.schedule.public_week', false)) {
        // D+2 through D+7 at 06:30 UTC: 6 logical calls/day.
        Schedule::command('sync:fixture-calendar --window=week')
            ->dailyAt('06:30')
            ->timezone('UTC')
            ->name('fixture-calendar-week')
            ->withoutOverlapping(180);
    }

    if (config('api_football.calendar.schedule.month', false)) {
        // D+8 through D+30 Wednesdays at 03:15 UTC: 23 logical calls/week.
        Schedule::command('sync:fixture-calendar --window=month')
            ->weeklyOn(
                (int) config('api_football.calendar.weekly_day', 3),
                (string) config('api_football.calendar.weekly_time', '03:15'),
            )
            ->timezone('UTC')
            ->name('fixture-calendar-month')
            ->withoutOverlapping(180);
    }
}

// ✅ ACTIVE — Fetch live football scores every 30 seconds (~2,880/day)
Schedule::job(new FetchLiveFixtures)
    ->everyThirtySeconds()
    ->name('api-football-live-poll')
    ->withoutOverlapping(2);

// ✅ ACTIVE — Finalize fixtures stuck in 2H/ET after 15+ min (FT cleanup)
Schedule::job(new FinalizeFinishedFixtures)
    ->everyFiveMinutes()
    ->withoutOverlapping();

if (config('api_football.hnl_daily_enabled') && now('UTC')->timestamp < strtotime(\App\Services\HnlDailyPolicy::EXPIRES_AT)) {
    Schedule::command('hnl:standings-refresh --execute')
        ->dailyAt('04:45')->timezone('UTC')->name('hnl-standings-daily')->withoutOverlapping(10);
}

// ✅ ACTIVE — sync:standings daily at 04:30 (~14 API calls, all leagues)
Schedule::command('sync:standings')
    ->dailyAt('04:30')
    ->name('sync-standings')
    ->withoutOverlapping();

// Batch overdue NS/TBD by featured league and season under the shared repair cap.
Schedule::command('fixtures:recover-overdue --apply')
    ->dailyAt('07:15')->timezone('UTC')->environments('production')->withoutOverlapping(60);

// Recover matches that stayed live after kickoff.
Schedule::job(new FixZombieFixtures)
    ->everyThirtyMinutes()
    ->name('fix-zombie-fixtures')
    ->withoutOverlapping();

// ──────────────────────────────────────────────────────────────────────────────
// PAUSED — API kvota hitno. Sve jobove pausirati osim FetchLiveFixtures.
// Re-enable after implementing per-day dedup and smarter throttling.
// ──────────────────────────────────────────────────────────────────────────────

// ❌ PAUSED — sync:fixtures every 2h (uses API calls per date)
// Schedule::command('sync:fixtures')
//     ->everyTwoHours();

// ❌ PAUSED — backfill 14 days of fixtures at 04:00
// Schedule::call(function() {
//     for ($i = 1; $i <= 14; $i++) {
//         if (\App\Models\ApiCallLog::getTodayCount() >= 6500) break;
//         \Illuminate\Support\Facades\Artisan::call('sync:fixtures', [
//             '--date' => now()->subDays($i)->format('Y-m-d')
//         ]);
//     }
// })->dailyAt('04:00')->name('backfill-fixtures');

// ❌ PAUSED — sync next 7 days of fixtures at 06:30
// Schedule::call(function() {
//     for ($i = 0; $i <= 7; $i++) {
//         if (\App\Models\ApiCallLog::getTodayCount() >= 6500) break;
//         \Illuminate\Support\Facades\Artisan::call('sync:fixtures', [
//             '--date' => now()->addDays($i)->format('Y-m-d')
//         ]);
//     }
// })->dailyAt('06:30')->name('sync-future-fixtures');

// ❌ PAUSED — Facebook pre-match post
// Schedule::command('facebook:pre-match --dry-run')
//     ->dailyAt('10:00')
//     ->name('facebook-pre-match');

// ❌ PAUSED — Facebook post-match results
// Schedule::command('facebook:post-match --dry-run')
//     ->dailyAt('23:30')
//     ->name('facebook-post-match');

// ❌ PAUSED — events backfill every hour (MAIN CAUSE of 5000+ individual fixture calls)
// This runs hourly and calls getFixtureById for EVERY fixture without events.
// Re-enable only as dailyAt('03:00') with --days=1 limit.
// Schedule::command('sync:events-backfill')->hourly();

// The command checks a persistent 72-hour deadline before any provider request.
if (config('api_football.budgets.scorers', 0) > 0) {
    Schedule::command('sync:top-scorers')->hourlyAt(15)->timezone('UTC')->name('sync-top-scorers');
}

// ❌ PAUSED — lineups every 30 min (1,100+ calls/day, filter not sufficient)
// Lineups are now dispatched only from FetchLiveFixtures for live top-league matches.
// Schedule::command('sync:lineups')->everyThirtyMinutes()->name('sync-lineups');

// ──────────────────────────────────────────────────────────────────────────────
// BASKETBALL — PAUSED (44 calls today, should be 0)
// ──────────────────────────────────────────────────────────────────────────────
// Schedule::call(function() {
//     $hasLive = \App\Models\BasketballGame::whereIn('status_short',
//         ['Q1','Q2','Q3','Q4','HT','OT','LIVE','BP','BT'])->exists();
//     if ($hasLive) {
//         \Illuminate\Support\Facades\Artisan::call('sync:basketball');
//     }
// })->everyFifteenMinutes()->name('basketball-live-check');

// Schedule::command('sync:basketball')->hourly()->name('basketball-hourly');

// // ──────────────────────────────────────────────────────────────────────────────
// // TENNIS — already paused
// // ──────────────────────────────────────────────────────────────────────────────
// Schedule::call(function() {
//    $liveStatuses = ['In Play','1st Set','2nd Set','3rd Set','4th Set','5th Set','Break Time'];
//    $hasLive = \App\Models\TennisMatch::whereIn('status', $liveStatuses)->exists();
//    if ($hasLive) {
//        \Illuminate\Support\Facades\Artisan::call('sync:tennis');
//    }
// })->everyFifteenMinutes()->name('tennis-live-check');
//
// Schedule::command('sync:tennis')->hourly()->name('tennis-hourly');

// ❌ PAUSED — fix stuck fixtures every 30 min
// Schedule::command('sync:fix-stuck')
//     ->everyThirtyMinutes()
//     ->name('sync-fix-stuck')
//     ->withoutOverlapping();
