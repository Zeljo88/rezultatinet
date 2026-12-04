<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\Response;

final class LegacySoccerController extends Controller
{
    /** Verified equivalents for historical Rezultati.net paths. */
    private const DESTINATIONS = [
        'usa' => '/liga/major-league-soccer',
        'usa/major-league-soccer' => '/liga/major-league-soccer',
        'europa-league' => '/liga/europa-liga',
        'champions-league' => '/liga/champions-liga',
        'england/premier-league' => '/liga/premier-league',
        'germany/bundesliga' => '/liga/bundesliga',
        'spain/laliga-santander' => '/liga/la-liga',
        'italy/serie-a' => '/liga/serie-a',
        'serbia/prva-liga' => '/liga/prva-liga-srbija',
        'slovenia/prva-liga' => '/liga/snl',
        'macedonia/first-league' => '/liga/prva-liga-makedonije',
        'bosnia/1st-league-fbih' => '/liga/prva-liga-fbih',
        'bosnia/1st-league-rs' => '/liga/prva-liga-rs',
        'bosnia/premijer-liga' => '/liga/premijer-liga-bih',
        'bosnia/premier-league' => '/liga/premijer-liga-bih',
        'montenegro/1-cfl' => '/liga/prva-liga-crne-gore',
        'montenegro/1-cfl/results' => '/liga/prva-liga-crne-gore/raspored?prikaz=rezultati',
        'croatia/1st-league' => '/liga/hnl',
        'serbia/super-liga' => '/liga/superliga-srbija',
        'france/ligue-1' => '/liga/ligue-1',
        'kosovo/superliga' => '/liga/superliga-kosova',
        'live' => '/nogomet',
    ];

    private const RETIRED = [
        'nepal',
        'summer-olympics-2012',
        'summer-olympics-2012-women',
        'summer-olympics-2012/concacaf-qualification-group-b',
    ];

    public function __invoke(string $path): Response
    {
        $path = rtrim($path, '/');
        $destination = self::DESTINATIONS[$path] ?? null;
        if ($destination !== null) {
            return redirect($destination, 301);
        }

        abort_unless(in_array($path, self::RETIRED, true), 404);

        return response()->view('errors.410', status: 410);
    }
}
