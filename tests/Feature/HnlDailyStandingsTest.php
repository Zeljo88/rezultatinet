<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HnlDailyStandingsTest extends TestCase
{
    public function test_only_the_enabled_season_registers_one_utc_refresh(): void
    {
        foreach ([
            [false, '2026-11-28', 0],
            [true, '2026-11-28', 1],
            [true, '2027-01-03', 1],
            [true, '2027-06-01', 0],
        ] as [$enabled, $date, $expected]) {
            $this->travelTo(Carbon::parse($date, 'UTC'));
            config(['api_football.hnl_daily_enabled' => $enabled]);
            $schedule = new Schedule('UTC');
            \Illuminate\Support\Facades\Schedule::swap($schedule);
            require base_path('routes/console.php');
            $events = collect($schedule->events())->where('description', 'hnl-standings-daily');
            $this->assertCount($expected, $events);
            if ($expected) {
                $event = $events->first();
                $this->assertSame('45 4 * * *', $event->expression);
                $this->assertSame('UTC', $event->timezone);
                $this->assertTrue($event->withoutOverlapping);
            }
        }
    }

    public function test_a_bad_saved_checksum_fails_before_the_refresh_can_run(): void
    {
        Http::preventStrayRequests();
        $service = $this->mock(\App\Services\ApiFootball\ApiFootballGateway::class);
        $service->shouldNotReceive('get');
        $this->artisan('hnl:standings-refresh', [
            '--execute' => true, '--saved-response' => __FILE__, '--sha256' => str_repeat('0', 64),
        ])->assertFailed();
        Http::assertNothingSent();
    }
}
