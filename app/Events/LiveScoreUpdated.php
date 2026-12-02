<?php
namespace App\Events;

use App\Models\Fixture;
use App\Support\FootballFixtureStatus;
use App\Support\MatchTime;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LiveScoreUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Fixture $fixture) {}

    public function broadcastOn(): array {
        return [
            new Channel('live-scores'),
            new Channel("league.{$this->fixture->league_id}"),
            new Channel("fixture.{$this->fixture->id}"),
        ];
    }

    public function broadcastAs(): string { return 'score.updated'; }

    public function broadcastWith(): array {
        $score = $this->fixture->score;
        $final = FootballFixtureStatus::isCompleted($this->fixture->status_short);
        return [
            'fixture_id' => $this->fixture->id,
            'match_day'  => $this->fixture->kick_off ? MatchTime::local($this->fixture->kick_off)->toDateString() : null,
            'status'     => $this->fixture->status_short,
            'minute'     => $this->fixture->elapsed_minute,
            'home_goals' => $final ? ($score?->home_fulltime ?? $score?->goals_home) : ($score?->goals_home ?? $score?->home_fulltime),
            'away_goals' => $final ? ($score?->away_fulltime ?? $score?->goals_away) : ($score?->goals_away ?? $score?->away_fulltime),
            'home_team'  => $this->fixture->homeTeam?->name,
            'away_team'  => $this->fixture->awayTeam?->name,
        ];
    }
}
