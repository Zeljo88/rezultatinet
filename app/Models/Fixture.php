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
    ];

    protected static function booted(): void
    {
        static::saving(function (self $fixture): void {
            $correction = self::KICKOFF_CORRECTIONS[$fixture->api_fixture_id] ?? null;
            if ($correction && $fixture->isDirty('kick_off') && $fixture->kick_off?->utc()->format('Y-m-d H:i:s') === $correction[0]) {
                $fixture->kick_off = $correction[1];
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
