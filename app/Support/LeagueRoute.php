<?php

namespace App\Support;

use App\Models\League;

final class LeagueRoute
{
    private const REGIONAL = [
        'superliga-kosova' => [
            'apiId' => 664, 'country' => 'Kosovo', 'title' => 'Superliga Kosova', 'subtitle' => 'Kosovo · Nogomet',
            'genitive' => 'Superlige Kosova', 'source' => 'https://ffk-kosova.com/garat/Albi-Mall-superliga',
            'sourceLabel' => 'Službeni podaci Nogometnog saveza Kosova',
        ],
        'prva-liga-makedonije' => [
            'apiId' => 371, 'country' => 'Macedonia', 'title' => 'Prva liga Sjeverne Makedonije', 'subtitle' => 'Sjeverna Makedonija · Nogomet',
            'genitive' => 'Prve lige Sjeverne Makedonije', 'source' => 'https://www.ffm.mk/en/natprevaruvanje/prva-mfl27/',
            'sourceLabel' => 'Službeni podaci Nogometnog saveza Sjeverne Makedonije',
        ],
        'prva-liga-crne-gore' => [
            'apiId' => 355, 'country' => 'Montenegro', 'title' => 'Prva liga Crne Gore', 'subtitle' => 'Crna Gora · Nogomet',
            'genitive' => 'Prve lige Crne Gore', 'source' => 'https://fscg.me/takmicenja/meridianbet-1-cfl/',
            'sourceLabel' => 'Službeni podaci Fudbalskog saveza Crne Gore',
        ],
        'snl' => [
            'apiId' => 373, 'country' => 'Slovenia', 'title' => 'Prva liga Slovenije (1. SNL)', 'subtitle' => 'Slovenija · Nogomet',
            'genitive' => 'Prve lige Slovenije', 'source' => 'https://www.nzs.si/klubi/moski/prva-liga-telemach/tekme',
            'sourceLabel' => 'Službeni podaci Nogometnog saveza Slovenije',
        ],
    ];

    public static function regional(string $slug): ?array
    {
        return self::REGIONAL[$slug] ?? null;
    }

    public static function resolve(string $slug, ?int $defaultId): League
    {
        $competition = self::regional($slug);
        $id = $competition['apiId'] ?? $defaultId;
        abort_if($id === null, 404);

        return League::where('api_league_id', $id)
            ->when($competition, fn ($query) => $query->where('country', $competition['country']))
            ->firstOrFail();
    }
}
