<?php

namespace App\Support;

use App\Models\League;

final class LeagueRoute
{
    private const COMPETITIONS = [
        'hnl'                 => 210,
        'superliga-srbija'    => 286,
        'premijer-liga-bih'   => 315,
        'champions-liga'      => 2,
        'europa-liga'         => 3,
        'konferencijska-liga' => 848,
        'premier-league'      => 39,
        'la-liga'             => 140,
        'serie-a'             => 135,
        'bundesliga'          => 78,
        'ligue-1'             => 61,
        'prva-liga-srbija'    => 287,
        'first-nl-hrvatska'   => 211,
        'hnl-2'               => 946,
        'prva-liga-fbih'      => 316,
        'prva-liga-rs'        => 317,
        'kup-hrvatska'        => 212,
        'kup-bosna'           => 314,
        'major-league-soccer'  => 253,
        'kup-srbija'          => 732,
    ];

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
            'showGoals' => true, 'tableSource' => 'https://www.nzs.si/klubi/moski/prva-liga-telemach/statistika?statistics=clubs',
            'apiId' => 373, 'country' => 'Slovenia', 'title' => 'Prva liga Slovenije (1. SNL)', 'subtitle' => 'Slovenija · Nogomet',
            'genitive' => 'Prve lige Slovenije', 'source' => 'https://www.nzs.si/klubi/moski/prva-liga-telemach/tekme',
            'sourceLabel' => 'Službeni podaci Nogometnog saveza Slovenije',
        ],
    ];

    public static function title(string $slug, string $fallback): string
    {
        return match ($slug) {
            'hnl' => 'SuperSport HNL', 'premijer-liga-bih' => 'Premijer liga BiH',
            'superliga-srbija' => 'Super liga Srbije', 'prva-liga-srbija' => 'Prva liga Srbije',
            'first-nl-hrvatska' => 'Prva NL', 'hnl-2' => 'Druga NL',
            'prva-liga-fbih' => 'Prva liga FBiH', 'prva-liga-rs' => 'Prva liga RS',
            'champions-liga' => 'Liga prvaka', 'europa-liga' => 'Europska liga',
            'konferencijska-liga' => 'Konferencijska liga',
            default => self::REGIONAL[$slug]['title'] ?? $fallback,
        };
    }

    public static function id(string $slug): ?int
    {
        return self::REGIONAL[$slug]['apiId'] ?? self::COMPETITIONS[$slug] ?? null;
    }

    public static function slugFor(?League $league): ?string
    {
        if (! $league) {
            return null;
        }
        foreach (self::REGIONAL as $slug => $competition) {
            if ($competition['apiId'] === (int) $league->api_league_id && $competition['country'] === $league->country) {
                return $slug;
            }
        }
        $slug = array_search((int) $league->api_league_id, self::COMPETITIONS, true);

        return $slug === false ? null : $slug;
    }

    public static function hasHub(string $slug): bool
    {
        return self::id($slug) !== null && $slug !== 'kup-srbija';
    }

    public static function hasSchedule(string $slug): bool
    {
        return self::id($slug) !== null && $slug !== 'major-league-soccer';
    }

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
