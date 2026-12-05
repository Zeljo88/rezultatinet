<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Fixture extends Model
{
    protected $fillable = [
        'api_fixture_id','league_id','home_team_id','away_team_id',
        'season','round','kick_off','status_long','status_short',
        'elapsed_minute','elapsed_extra','venue_name','referee','lineups_fetched_at'
    ];

    protected $casts = [
        'kick_off' => 'datetime',
        'lineups_fetched_at' => 'datetime',
    ];

    // Apply federation-confirmed corrections only to the specific conflicting provider timestamp.
    private const KICKOFF_CORRECTIONS = [
        // NZS, Aluminij–Mura on 4 December 2026 at 15:00 in Ljubljana.
        1558054 => ['2026-12-04 16:30:00', '2026-12-04 14:00:00'],
        // UEFA moved Celje–Olympiacos to 18:45 CET on 10 December 2026.
        1636240 => ['2026-12-10 20:00:00', '2026-12-10 17:45:00'],
        // Official FFM, La Liga and Premier League schedules checked 5 December.
        // Only replace the exact outdated feed time for each provider identity.
        1551427 => ['2026-07-25 15:40:00', '2026-07-25 15:30:00'],
        1570486 => ['2026-12-13 16:00:00', '2026-12-11 20:00:00'],
        1570488 => ['2026-12-13 16:00:00', '2026-12-12 13:00:00'],
        1570492 => ['2026-12-13 16:00:00', '2026-12-12 15:15:00'],
        1570489 => ['2026-12-13 16:00:00', '2026-12-12 17:30:00'],
        1570484 => ['2026-12-13 16:00:00', '2026-12-12 20:00:00'],
        1570483 => ['2026-12-13 16:00:00', '2026-12-13 13:00:00'],
        1570485 => ['2026-12-13 16:00:00', '2026-12-13 15:15:00'],
        1570491 => ['2026-12-13 16:00:00', '2026-12-13 17:30:00'],
        1570490 => ['2026-12-13 16:00:00', '2026-12-13 20:00:00'],
        1570487 => ['2026-12-13 16:00:00', '2026-12-14 20:00:00'],
        1557571 => ['2027-01-16 15:00:00', '2027-01-16 12:30:00'],
        1557567 => ['2027-01-16 15:00:00', '2027-01-16 17:30:00'],
        1557568 => ['2027-01-16 15:00:00', '2027-01-17 14:00:00'],
        1557576 => ['2027-01-16 15:00:00', '2027-01-17 16:30:00'],
        1557569 => ['2027-01-16 15:00:00', '2027-01-18 20:00:00'],
        1557577 => ['2027-01-23 15:00:00', '2027-01-23 17:30:00'],
        1557578 => ['2027-01-23 15:00:00', '2027-01-23 20:00:00'],
        1557579 => ['2027-01-23 15:00:00', '2027-01-24 14:00:00'],
        1557580 => ['2027-01-23 15:00:00', '2027-01-24 14:00:00'],
        1557585 => ['2027-01-23 15:00:00', '2027-01-24 14:00:00'],
        1557586 => ['2027-01-23 15:00:00', '2027-01-24 14:00:00'],
        1557584 => ['2027-01-23 15:00:00', '2027-01-24 16:30:00'],
        1557583 => ['2027-01-23 15:00:00', '2027-01-25 20:00:00'],
        1557593 => ['2027-01-30 15:00:00', '2027-01-30 12:30:00'],
        1557590 => ['2027-01-30 15:00:00', '2027-01-30 17:30:00'],
        1557588 => ['2027-01-30 15:00:00', '2027-01-31 14:00:00'],
        1557591 => ['2027-01-30 15:00:00', '2027-01-31 14:00:00'],
        1557592 => ['2027-01-30 15:00:00', '2027-01-31 14:00:00'],
        1557596 => ['2027-01-30 15:00:00', '2027-01-31 14:00:00'],
        1557594 => ['2027-01-30 15:00:00', '2027-01-31 16:30:00'],
        1557589 => ['2027-01-30 15:00:00', '2027-02-01 20:00:00'],
        1570501 => ['2026-12-20 16:00:00', '2026-12-19 13:00:00'],
        1570502 => ['2026-12-20 16:00:00', '2026-12-19 15:15:00'],
        1570499 => ['2026-12-20 16:00:00', '2026-12-19 17:30:00'],
        1570495 => ['2026-12-20 16:00:00', '2026-12-19 20:00:00'],
        1570500 => ['2026-12-20 16:00:00', '2026-12-20 13:00:00'],
        1570496 => ['2026-12-20 16:00:00', '2026-12-20 15:15:00'],
        1570493 => ['2026-12-20 16:00:00', '2026-12-20 17:30:00'],
        1570498 => ['2026-12-20 16:00:00', '2026-12-20 17:30:00'],
        1570497 => ['2026-12-20 16:00:00', '2026-12-20 20:00:00'],
        1570494 => ['2026-12-20 16:00:00', '2026-12-21 20:00:00'],
    ];

    protected static function booted(): void
    {
        static::saving(function (self $fixture): void {
            $correction = self::KICKOFF_CORRECTIONS[$fixture->api_fixture_id] ?? null;
            if ($correction && $fixture->isDirty('kick_off') && $fixture->kick_off?->utc()->format('Y-m-d H:i:s') === $correction[0]) {
                // A subsequent genuine move takes precedence over a replay of the old feed.
                $previous = $fixture->getRawOriginal('kick_off');
                $fixture->kick_off = $previous && $previous !== $correction[0] ? $previous : $correction[1];
            }
        });
    }

    public function league()    { return $this->belongsTo(League::class); }
    public function homeTeam()  { return $this->belongsTo(Team::class, 'home_team_id'); }
    public function awayTeam()  { return $this->belongsTo(Team::class, 'away_team_id'); }
    public function score()     { return $this->hasOne(FixtureScore::class); }
    public function events()    { return $this->hasMany(FixtureEvent::class); }
    public function lineups()   { return $this->hasMany(FixtureLineup::class); }

    public function scopeLive($q) {
        return $q->whereIn('status_short', ['1H','2H','HT','ET','BT','P','SUSP','INT','LIVE']);
    }

    public function scopeToday($q) {
        return $q->whereDate('kick_off', today());
    }
}
