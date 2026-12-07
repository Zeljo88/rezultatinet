<?php

namespace App\Support;

use App\Models\Team;
use Illuminate\Support\Collection;

/** Public club URLs only. MatchRoute must continue to see the original stored slug. */
final class ClubRoute
{
    // Reviewed against the 2026/27 domestic tables and all existing routes on 7 December.
    // Keep these provider identities stable if a team changes its name or division.
    public const FALLBACK = [
        // League 39
        63 => 'leeds',
        64 => 'hull-city',
        746 => 'sunderland',
        1346 => 'coventry',
        // League 61
        97 => 'lorient',
        110 => 'estac-troyes',
        114 => 'paris-fc',
        1298 => 'le-mans',
        // League 78
        174 => 'fc-schalke-04',
        175 => 'hamburger-sv',
        185 => 'sc-paderborn-07',
        192 => '1-fc-koln',
        1660 => 'sv-elversberg',
        // League 135
        488 => 'sassuolo',
        // League 140
        535 => 'malaga',
        539 => 'levante',
        544 => 'deportivo-la-coruna',
        797 => 'elche',
        4665 => 'racing-santander',
        // League 211
        1021 => 'hnk-cibalia',
        1471 => 'dugopolje',
        1479 => 'sesvete',
        1481 => 'kustosija',
        1487 => 'bsk-bijelo-brdo',
        5708 => 'jadran-lp',
        5722 => 'segesta-sisak',
        5730 => 'vukovar',
        6241 => 'hrvace',
        6246 => 'opatija',
        6254 => 'croatia-zmijavci',
        6255 => 'dubrava-zagreb',
        6256 => 'orijent-1919',
        8593 => 'mladost-zdralovi',
        15295 => 'karlovac-1919',
        22416 => 'dinamo-zagreb-u21',
        // League 316
        3376 => 'rudar-kakanj',
        3380 => 'tosk-tesanj',
        3382 => 'zvijezda-gradacac',
        4278 => 'bratstvo-gracanica',
        4288 => 'vitez',
        4297 => 'travnik',
        4298 => 'capljina',
        7528 => 'buducnost-banovici',
        7529 => 'jedinstvo-bihac',
        7531 => 'radnik-hadzici',
        17372 => 'tomislav',
        17901 => 'stupcanica-olovo',
        // League 317
        3362 => 'zvijezda-09',
        3369 => 'kozara-gradiska',
        3370 => 'leotar',
        3377 => 'rudar-prijedor',
        3378 => 'slavija',
        4285 => 'sutjeska-foca',
        4291 => 'drina-zvornik',
        15290 => 'velez-nevesinje',
        17374 => 'omarska',
        19561 => 'famos-vojkovici',
        21737 => 'fk-romanija-pale',
        26989 => 'fk-majevica-lopare',
        28055 => 'potkozarje',
        // League 355
        579 => 'buducnost-podgorica',
        673 => 'sutjeska',
        3740 => 'mornar',
        3741 => 'petrovac',
        3742 => 'arsenal-tivat',
        3744 => 'bokelj',
        3745 => 'decic',
        3748 => 'jezero',
        16749 => 'mladost-dg',
        // League 371
        574 => 'vardar-skopje',
        4331 => 'sileks',
        4332 => 'skopje',
        4333 => 'bregalnica-stip',
        4348 => 'tikves',
        19753 => 'aresimi',
        22153 => 'bashkimi-kumanovo',
        24781 => 'shkendija-haracine',
        // League 664
        4132 => 'feronikeli',
        14396 => 'vushtrria',
        // League 946
        1020 => 'inter-zapresic',
        1472 => 'hrvatski-dragovoljac',
        1477 => 'lucko',
        1480 => 'solin',
        5705 => 'bjelovar',
        5710 => 'koprivnica',
        5711 => 'krizevci',
        5731 => 'zagora',
        6250 => 'slavonija-pozega',
        8580 => 'grobnican-cavle',
        8582 => 'uljanik',
        8589 => 'uskok-klis',
        8599 => 'varteks-varazdin',
        8602 => 'dugo-selo',
        8605 => 'jarun',
        8607 => 'trnje',
    ];

    public static function resolve(string $slug): Team
    {
        $team = Team::where('slug', $slug)->first();
        if ($team) {
            return $team;
        }
        $provider = array_search($slug, self::FALLBACK, true);
        abort_if($provider === false, 404);
        $team = Team::where('api_team_id', $provider)->firstOrFail();
        if (filled($team->slug)) {
            // Livewire overrides the redirect helper during mount. Return a real HTTP 301.
            abort(new \Illuminate\Http\RedirectResponse(route('team.page', ['slug' => $team->slug]), 301));
        }
        return $team;
    }

    /** Key by internal team ID. Check possible conflicts in one query for the entire table. */
    public static function slugs(iterable $teams): Collection
    {
        $stored = $fallback = [];
        foreach ($teams as $team) {
            if (!$team) {
                continue;
            }
            if (filled($team->slug)) {
                $stored[$team->id] = $team->slug;
            } elseif (isset(self::FALLBACK[$team->api_team_id])) {
                $fallback[$team->id] = self::FALLBACK[$team->api_team_id];
            }
        }
        if ($fallback) {
            $taken = Team::whereIn('slug', array_values($fallback))->pluck('slug')->map(fn ($slug) => strtolower($slug))->all();
            $stored += array_diff($fallback, $taken);
        }
        return collect($stored);
    }
}
