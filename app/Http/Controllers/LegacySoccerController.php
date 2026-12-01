<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;

final class LegacySoccerController extends Controller
{
    /** Verified equivalents for historical Rezultati.net paths. */
    private const DESTINATIONS = [
        'usa' => '/liga/major-league-soccer',
        'usa/major-league-soccer' => '/liga/major-league-soccer',
        'europa-league' => '/liga/europa-liga',
        'champions-league' => '/liga/champions-liga',
        'england/premier-league' => '/liga/premier-league',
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

    public function __invoke(string $path): RedirectResponse
    {
        $path = rtrim($path, '/');
        $destination = self::DESTINATIONS[$path] ?? null;
        if ($destination !== null) {
            return redirect($destination, 301);
        }

        abort(in_array($path, self::RETIRED, true) ? 410 : 404);
    }
}
