<?php

namespace Tests\Unit;

use App\Models\Fixture;
use App\Support\ReviewedFixtures;
use PHPUnit\Framework\TestCase;

class ReviewedFixturesTest extends TestCase
{
    public function test_croatian_return_legs_reject_repeated_first_leg_sides_before_and_after_insertion(): void
    {
        foreach ([1595325 => [8599, 8580], 1595327 => [1020, 5711]] as $id => [$home, $away]) {
            $this->assertTrue(ReviewedFixtures::protects($id));
            foreach ([null, new Fixture(['api_fixture_id' => $id])] as $fixture) {
                $row = ['fixture' => ['id' => $id, 'status' => ['short' => 'NS']],
                    'teams' => ['home' => ['id' => $away], 'away' => ['id' => $home]]];
                $this->assertTrue(ReviewedFixtures::rejects($fixture, $row));
                $row['teams'] = ['home' => ['id' => $home], 'away' => ['id' => $away]];
                $this->assertFalse(ReviewedFixtures::rejects($fixture, $row));
                $row['fixture']['status']['short'] = 'FT';
                $this->assertFalse(ReviewedFixtures::rejects($fixture, $row));
            }
        }
    }

    public function test_only_known_stale_feed_states_are_rejected(): void
    {
        $rayo = new Fixture(['api_fixture_id' => 1570410, 'status_short' => 'NS']);
        $this->assertTrue(ReviewedFixtures::rejects($rayo, ['fixture' => ['date' => '2026-10-10T14:00:00+02:00', 'status' => ['short'=>'INT']]]));
        $this->assertFalse(ReviewedFixtures::rejects($rayo, ['fixture' => ['date' => '2026-12-09T20:00:00+01:00', 'status' => ['short'=>'1H']]]));
        $reversed = new Fixture(['api_fixture_id'=>1590189]);
        $this->assertTrue(ReviewedFixtures::rejects($reversed, ['teams'=>['home'=>['id'=>5730]]]));
        $this->assertFalse(ReviewedFixtures::rejects($reversed, ['teams'=>['home'=>['id'=>6255]]]));
        $award = new Fixture(['api_fixture_id'=>1595279,'status_short'=>'AWD']);
        $this->assertTrue(ReviewedFixtures::rejects($award, ['fixture'=>['status'=>['short'=>'FT']], 'goals'=>['home'=>2,'away'=>1]]));
        $this->assertFalse(ReviewedFixtures::rejects(new Fixture(['api_fixture_id'=>123]), ['fixture'=>['status'=>['short'=>'FT']]]));
    }
}
