{{-- hnl-page-contract:1 --}}
@php
    // Old classes supply only the unchanged baseline contract. Never infer HNL
    // support from the route alone or replace absent data with invented rows.
    $useHnl = is_array($hnlPage ?? null)
        && ($hnlPage['version'] ?? null) === 1
        && ($hnlPage['leagueId'] ?? null) === 835
        && ($hnlPage['slug'] ?? null) === 'hnl'
        && $slug === 'hnl' && (int) $league->id === 835
        && isset($hnlPage['data']['seoH1'], $hnlPage['data']['seasonLabel'],
            $hnlPage['data']['seoDescription'], $hnlPage['data']['seoUpcoming'],
            $hnlPage['data']['seoRecent'], $hnlPage['data']['hnlFreshness'],
            $hnlPage['data']['fixtures'], $hnlPage['data']['standings']);
    if ($useHnl) {
        $seoH1 = $hnlPage['data']['seoH1'];
        $seasonLabel = $hnlPage['data']['seasonLabel'];
        $seoDescription = $hnlPage['data']['seoDescription'];
        $seoUpcoming = $hnlPage['data']['seoUpcoming'];
        $seoRecent = $hnlPage['data']['seoRecent'];
        $hnlFreshness = $hnlPage['data']['hnlFreshness'];
        $hnlTable = $hnlPage['data']['hnlTable'] ?? null;
        $fixtures = $hnlPage['data']['fixtures'];
        $standings = $hnlPage['data']['standings'];
    }
@endphp
<div class="league-centre">
    @php
        $archiveLink = $tableArchiveUrl ?? null;
        $inArchive = !empty($showTableArchive) && $archiveLink;
        $displaySeason = $inArchive ? '2025/26' : ($headingSeason ?? $standingsLabel ?? $seasonLabel);
        $currentLink = route('league.page', $slug).'#tablica';
        $currentLabel = 'Aktualna tablica';
        $archiveText = in_array($slug, ['snl', 'superliga-srbija', 'prva-liga-srbija'], true) ? 'Arhiva 2025/26' : 'Konačna tablica 2025/26';
        if (!$useHnl && !isset($seasonStandings)) $archiveText = 'Tablica 2025/26';
    @endphp
    @if($useHnl)
        @php
            $knownSeason = $seasonLabel !== \App\Support\LeagueSeason::FALLBACK;
            $currentTableAnchor = $knownSeason ? 'tablica-'.str_replace('/', '-', $seasonLabel) : 'tablica-dostupnost';
            $tableAnchor = $hnlTable['anchor'] ?? $currentTableAnchor;
            $tableSeason = $hnlTable['seasonLabel'] ?? $seasonLabel;
            $tableRows = $hnlTable['rows'] ?? $standings;
            $archive = $hnlTable['archive'] ?? false;
            $venue = $hnlTable['venue'] ?? 'overall';
            $venueLabels = ['overall' => 'Ukupno', 'home' => 'Domaći', 'away' => 'Gosti'];
            $showFreshness = !$archive && $venue === 'overall';
        @endphp
        @php
            $archiveLink = ($hnlTable['hasArchive'] ?? false) ? $hnlTable['archiveUrl'].'#tablica-'.str_replace('/', '-', $hnlTable['archiveLabel']) : null;
            $currentLink = route('league.page', $slug).'#'.$currentTableAnchor;
            $currentLabel = $knownSeason ? $seasonLabel : 'Aktualna sezona';
        @endphp
        @include('livewire.partials.league-header', ['pageName' => 'Tablica', 'heading' => 'SuperSport HNL', 'displaySeason' => $tableSeason, 'inArchive' => $archive])
        @include('livewire.partials.league-summary')
        <section id="{{ $tableAnchor }}" tabindex="-1" class="league-standing league-hnl bg-[#111] border border-[#2a2a2a] rounded-xl p-4">
            <h2 class="text-lg font-bold text-white mb-3">{{ $archive ? 'Konačna tablica HNL' : 'Tablica HNL' }} — {{ $tableSeason }}</h2>
            @if($hnlTable && !$archive && $knownSeason && !empty($standings))
                <nav aria-label="Prikaz poretka" class="flex flex-wrap gap-2 mb-3">
                    @foreach(['overall' => null, 'home' => 'domaci', 'away' => 'gosti'] as $key => $param)
                        <a href="{{ route('league.page', $param ? ['slug' => 'hnl', 'poredak' => $param] : ['slug' => 'hnl']) }}#{{ $tableAnchor }}" @if($venue === $key) aria-current="true" @endif class="px-3 py-1.5 rounded-lg text-sm font-semibold {{ $venue === $key ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-300 border border-[#2a2a2a] hover:text-white' }}">{{ $venueLabels[$key] }}</a>
                    @endforeach
                </nav>
            @endif
            @if(empty($tableRows))
                @if($venue !== 'overall' && !empty($standings))
                    <p class="text-gray-400 text-sm">Poredak za ovaj prikaz nije dostupan dok se rezultati ne usklade s ukupnom tablicom.</p>
                @else
                    <p class="text-gray-400 text-sm">{{ $knownSeason || $archive ? 'Tablica za sezonu '.$tableSeason.' još nije dostupna.' : 'Tablica nije dostupna: sezona nije potvrđena.' }}</p>
                @endif
            @else
                @if($showFreshness)
                <p class="text-gray-400 text-xs mb-3">
                    @if($hnlFreshness['validatedAt'] ?? null)
                        <span data-sitemap-ignore>
                        Zadnja provjera podataka <time datetime="{{ $hnlFreshness['validatedAt']->toIso8601String() }}">{{ \App\Support\MatchTime::local($hnlFreshness['validatedAt'])->format('d.m.Y. H:i T') }}</time>.
                        Najstarija izvorna izmjena među klubovima {{ \App\Support\MatchTime::local($hnlFreshness['sourceAt'])->format('d.m.Y. H:i T') }}.
                        </span>
                    @endif
                    <a href="https://hnl.hr/supersport-hnl/ljestvica/" class="text-[#CCFF00] hover:underline">Službena ljestvica SuperSport HNL-a</a>
                </p>
                @endif
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-gray-300">
                        <caption class="league-key">@if($venue !== 'overall') {{ $venueLabels[$venue] }} · @endif U: utakmice · P/N/I: pobjede/neriješeno/izgubljeno · G: golovi · GR: razlika · B: bodovi</caption>
                        <thead><tr><th scope="col">#</th><th scope="col" class="text-left">Klub</th><th scope="col">U</th><th scope="col">P/N/I</th><th scope="col">G</th><th scope="col">GR</th><th scope="col">B</th></tr></thead>
                        <tbody>
                            @foreach($tableRows as $row)
                                <tr class="border-b border-[#2a2a2a]">
                                    <td class="py-3">{{ $row['rank'] ?? '–' }}</td>
                                    <th scope="row" class="text-left py-3">@if(!empty($row['team_logo']))<img class="club-crest" src="{{ $row['team_logo'] }}" alt="" loading="lazy" onerror="this.hidden=true">@endif@if($row['team_slug'])<a href="/tim/{{ $row['team_slug'] }}" class="hover:text-[#CCFF00]">{{ $row['team_name'] }}</a>@else{{ $row['team_name'] }}@endif</th>
                                    <td class="text-center">{{ $row['played'] ?? '–' }}</td><td class="text-center">{{ $row['win'] ?? '–' }}/{{ $row['draw'] ?? '–' }}/{{ $row['lose'] ?? '–' }}</td><td class="text-center">{{ $row['goals_for'] ?? '–' }}:{{ $row['goals_against'] ?? '–' }}</td><td class="text-center">{{ $row['goal_diff'] ?? '–' }}</td><td class="text-center font-bold text-white">{{ $row['points'] ?? '–' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($showFreshness)
                <p data-sitemap-ignore class="text-gray-400 text-xs mt-3">
                    @if($hnlFreshness['oldest'])
                        Zadnja zabilježena izmjena: {{ \App\Support\MatchTime::local($hnlFreshness['oldest'])->format('d.m.Y H:i T') }}@if($hnlFreshness['oldest']->ne($hnlFreshness['newest'])) – {{ \App\Support\MatchTime::local($hnlFreshness['newest'])->format('d.m.Y H:i T') }}@endif.
                    @endif
                    @if($hnlFreshness['missing']) Vrijeme zadnje izmjene nije dostupno za sve zapise.@endif
                    @if($hnlFreshness['stale']) Podaci možda nisu ažurni.@endif
                </p>
                @endif
            @endif
        </section>
        <h2 id="utakmice" class="league-games-title">Utakmice · {{ $seasonLabel }}</h2>
        <p class="text-gray-400 text-sm mb-3">{{ $knownSeason ? 'Prikazane su evidentirane utakmice sezone '.$seasonLabel.'.' : 'Aktuelna sezona nije potvrđena: nema evidentiranih termina u posljednjih 45 dana do sada. Samo budući ili stariji zapisi nisu potvrda aktuelne sezone; arhivske tablice nisu prikazane kao aktuelne.' }}</p>
        <div class="flex flex-wrap gap-2 mb-4" aria-label="Period utakmica">
            @foreach(['yesterday' => 'Jučer', 'today' => 'Danas', 'tomorrow' => 'Sutra', 'recent' => 'Zadnjih 7 dana'] as $key => $label)
                <button wire:click="setTab('{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}" class="px-3 py-1.5 rounded-lg text-sm font-semibold cursor-pointer {{ $tab === $key ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-400 border border-[#2a2a2a]' }}">{{ $label }}</button>
            @endforeach
        </div>
        @if(empty($fixtures))
            <p class="text-gray-400 text-sm mb-4">{{ $tab === 'today' ? 'Danas nema evidentiranih utakmica' : 'Nema evidentiranih utakmica za odabrani period' }}{{ $knownSeason ? ' za sezonu '.$seasonLabel : '' }} (Europe/Zagreb).</p>
        @endif
        <div class="space-y-4">
            @foreach([
                ['key' => 'selected', 'title' => 'Odabrani period', 'rows' => $fixtures],
                ['key' => 'recent', 'title' => 'Posljednjih 5 dostupnih rezultata', 'rows' => $seoRecent],
                ['key' => 'upcoming', 'title' => 'Sljedeće zakazane utakmice', 'rows' => $seoUpcoming],
            ] as $section)
                @if($section['key'] !== 'selected' || !empty($section['rows']))
                <section data-hnl-section="{{ $section['key'] }}" class="bg-[#111] border border-[#2a2a2a] rounded-xl overflow-hidden">
                    <h2 class="text-lg font-bold text-white px-4 py-3 border-b border-[#2a2a2a]">{{ $section['title'] }} — {{ $seasonLabel }}</h2>
                    @if(empty($section['rows']))
                        <p class="text-gray-400 text-sm px-4 py-3">{{ !$knownSeason ? 'Podaci nisu dostupni dok sezona nije potvrđena.' : ($section['key'] === 'upcoming' ? 'Trenutačno nemamo evidentirane naredne utakmice za sezonu '.$seasonLabel.'.' : 'Nemamo evidentirane završene utakmice za sezonu '.$seasonLabel.'.') }}</p>
                    @else
                        <ul class="divide-y divide-[#2a2a2a]">
                            @foreach($section['rows'] as $f)
                                <li data-hnl-match="{{ $f['id'] }}" wire:key="hnl-{{ $section['key'] }}-{{ $f['id'] }}" class="px-4 py-3 text-sm">
                                    <span class="block text-gray-400 text-xs mb-1">{{ \App\Support\MatchTime::local($f['kick_off'])->format('d.m.Y H:i T') }} · {{ $f['status_label'] }}</span>
                                    @if($f['match_url'])<a href="{{ $f['match_url'] }}" class="text-white font-semibold hover:text-[#CCFF00]">@else<span class="text-white font-semibold">@endif
                                        {{ $f['home_team_name'] }}
                                        @if($f['result']) {{ $f['result'][0] }}–{{ $f['result'][1] }} @else — @endif
                                        {{ $f['away_team_name'] }}
                                    @if($f['match_url'])</a>@else</span>@endif
                                    @if(in_array($f['status_short'], \App\Support\LeagueSeason::RESULTS, true) && !$f['result'])
                                        <span class="block text-gray-400 text-xs mt-1">{{ $f['result_message'] }}</span>
                                    @endif
                                    @if($f['penalties'])
                                        <span class="block text-gray-300 text-xs mt-1">Igra {{ $f['result'][0] }}–{{ $f['result'][1] }}; jedanaesterci {{ $f['penalties'][0] }}–{{ $f['penalties'][1] }}. Pobjednik prema evidentiranim jedanaestercima: {{ $f['winner'] }}.</span>
                                    @endif
                                    <span class="block text-xs text-[#CCFF00] mt-1">
                                        @foreach(['home', 'away'] as $side)
                                            @if($f[$side.'_team_slug'])<a href="/tim/{{ $f[$side.'_team_slug'] }}" class="hover:underline mr-3">{{ $f[$side.'_team_name'] }}</a>@endif
                                        @endforeach
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        @if($section['key'] === 'recent')
                            <p class="px-4 py-3 text-gray-400 text-xs">Posljednji dostupni rezultat: {{ \App\Support\MatchTime::local($seoRecent[0]['kick_off'])->format('d.m.Y.') }} Prikazujemo dostupne zapise, ne cjelokupan raspored. Datumi utakmica nisu vrijeme provjere rezultata.</p>
                            @php
                                $scoreTimes = collect($seoRecent)->pluck('score_updated_at')->filter()->sort()->values();
                            @endphp
                            <p data-sitemap-ignore class="px-4 pb-3 text-gray-400 text-xs">
                                @if($scoreTimes->isNotEmpty())
                                    Zadnja zabilježena izmjena rezultata: {{ \App\Support\MatchTime::local($scoreTimes->first())->format('d.m.Y H:i T') }}@if($scoreTimes->first() !== $scoreTimes->last()) – {{ \App\Support\MatchTime::local($scoreTimes->last())->format('d.m.Y H:i T') }}@endif.
                                @endif
                                @if($scoreTimes->count() !== count($seoRecent)) Vrijeme zadnje izmjene {{ $scoreTimes->isEmpty() ? 'nije dostupno' : 'nije dostupno za sve rezultate' }}.@endif
                            </p>
                        @endif
                    @endif
                    @if($section['key'] === 'upcoming')
                        <a class="block px-4 py-3 text-sm text-[#CCFF00] hover:underline" href="/liga/hnl/raspored">Raspored i svi dostupni rezultati HNL-a</a>
                    @endif
                </section>
                @endif
            @endforeach

            <p class="text-gray-400 text-sm">{{ $seoDescription }}</p>
        </div>
    @else
    @include('livewire.partials.league-header', ['pageName' => 'Tablica', 'heading' => $tableDisplay['title'] ?? \App\Support\LeagueRoute::title($slug, $league->name)])
    @include('livewire.partials.league-summary')
    @if(isset($seasonStandings))
        @include('livewire.season-standings')
    @else
        @include('livewire.partials.stored-standings')
    @endif

    @if(empty($storedArchive))
        <h2 id="utakmice" tabindex="-1" class="league-games-title">Utakmice @if($inArchive) · {{ $seasonLabel }} @endif</h2>
        @if(!empty($leagueRound))
            @include('livewire.partials.league-round', ['season' => $seasonLabel])
        @endif
        <div class="flex flex-wrap gap-2 mb-4">
            <button wire:click="setTab('yesterday')" class="px-3 py-1.5 rounded-lg text-sm font-semibold transition cursor-pointer {{ $tab === 'yesterday' ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-400 hover:text-white border border-[#2a2a2a]' }}">Jučer</button>
            <button wire:click="setTab('today')" class="px-3 py-1.5 rounded-lg text-sm font-semibold transition cursor-pointer {{ $tab === 'today' ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-400 hover:text-white border border-[#2a2a2a]' }}">Danas</button>
            <button wire:click="setTab('tomorrow')" class="px-3 py-1.5 rounded-lg text-sm font-semibold transition cursor-pointer {{ $tab === 'tomorrow' ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-400 hover:text-white border border-[#2a2a2a]' }}">Sutra</button>
            <button wire:click="setTab('recent')" class="px-3 py-1.5 rounded-lg text-sm font-semibold transition cursor-pointer {{ $tab === 'recent' ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-400 hover:text-white border border-[#2a2a2a]' }}">Zadnjih 7 dana</button>
        </div>

        @if(empty($fixtures))
            <div class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl p-12 text-center">
                <div class="text-5xl mb-3">⚽</div>
                <p class="text-gray-400 text-lg font-semibold">Nema utakmica za ovaj period.</p>
            </div>
        @else
            <div class="border border-[#2a2a2a] rounded-xl overflow-hidden">
                @foreach($fixtures as $i => $fixture)
                @php
                    $isLive = $fixture['is_live'];
                    $isFT   = $fixture['is_ft'];
                    $hasScore = $isLive || $isFT;
                @endphp
                <div class="relative flex items-center px-3 py-3 hover:bg-[#222] transition border-b border-[#2a2a2a] last:border-0 {{ $i % 2 === 0 ? 'bg-[#0f0f0f]' : 'bg-[#161616]' }}">
                    <div class="w-12 text-center flex-shrink-0">
                        @if($isLive)
                            <span class="text-[#FF3B30] text-xs font-black">{{ $fixture['elapsed_minute'] ?? '' }}'</span>
                        @elseif(($fixture['status_short'] ?? '') === 'HT')
                            <span class="text-yellow-400 text-xs font-bold">HT</span>
                        @elseif($isFT)
                            <span class="text-gray-500 text-xs font-medium">{{ $fixture['status_short'] === 'AWD' ? 'Službeno' : 'FT' }}</span>
                        @else
                            <span class="text-gray-500 text-xs">{{ ($fixture['status_short'] ?? '') === 'TBD' ? 'Satnica nije potvrđena' : (isset($fixture['kick_off']) ? \App\Support\MatchTime::local($fixture['kick_off'])->format('H:i') : '--:--') }}</span>
                        @endif
                    </div>
                    <div class="flex-1 flex items-center px-2">
                        <div class="flex-1 flex items-center justify-end gap-2 pr-3">
                            @if($fixture['home_team_logo'])
                                <img src="{{ $fixture['home_team_logo'] }}" class="w-5 h-5 object-contain" alt="" loading="lazy">
                            @endif
                            @if($fixture['home_team_slug'])<a href="/tim/{{ $fixture['home_team_slug'] }}" class="relative z-10 text-sm font-semibold {{ $isLive ? 'text-white' : 'text-gray-300' }} hover:text-[#CCFF00] transition">{{ $fixture['home_team_name'] }}</a>@else<span class="text-sm font-semibold text-gray-300">{{ $fixture['home_team_name'] }}</span>@endif
                        </div>
                        <a href="{{ $fixture['match_url'] ?? '/utakmica/'.$fixture['id'] }}"
                           class="flex items-center gap-1 min-w-[60px] justify-center"
                           aria-label="{{ $fixture['home_team_name'] }} — {{ $fixture['away_team_name'] }}">
                            <span class="absolute inset-0" aria-hidden="true"></span>
                            @if($hasScore)
                                <span class="text-lg font-black {{ $isLive ? 'text-[#CCFF00]' : 'text-white' }}">{{ $fixture['score_home'] ?? '0' }}</span>
                                <span class="text-gray-500 text-sm">-</span>
                                <span class="text-lg font-black {{ $isLive ? 'text-[#CCFF00]' : 'text-white' }}">{{ $fixture['score_away'] ?? '0' }}</span>
                            @else
                                <span class="text-gray-500 text-sm font-bold">-</span>
                            @endif
                        </a>
                        <div class="flex-1 flex items-center gap-2 pl-3">
                            @if($fixture['away_team_logo'])
                                <img src="{{ $fixture['away_team_logo'] }}" class="w-5 h-5 object-contain" alt="" loading="lazy">
                            @endif
                            @if($fixture['away_team_slug'])<a href="/tim/{{ $fixture['away_team_slug'] }}" class="relative z-10 text-sm font-semibold {{ $isLive ? 'text-white' : 'text-gray-300' }} hover:text-[#CCFF00] transition">{{ $fixture['away_team_name'] }}</a>@else<span class="text-sm font-semibold text-gray-300">{{ $fixture['away_team_name'] }}</span>@endif
                        </div>
                    </div>
                    <div class="w-14 text-right flex-shrink-0">
                        @if($isLive)
                            <span class="inline-block bg-[#FF3B30] text-white text-[10px] font-bold px-1.5 py-0.5 rounded">UZIVO</span>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        @endif

    {{-- ============================================================ --}}
    {{-- SEO CONTENT BLOCKS — SSR rendered, Google-indexable          --}}
    {{-- ============================================================ --}}
    <div class="mt-10 space-y-8">

        {{-- League description + link to full standings --}}
        @if(!isset($seasonStandings))
        <section class="bg-[#111] border border-[#2a2a2a] rounded-xl px-5 py-4">
            <p class="text-gray-300 text-sm leading-relaxed">{{ $seoDescription }}</p>
        </section>
        @endif

        {{-- Recent results with canonical match and team links --}}
        @if(!empty($seoRecent))
        <section class="bg-[#111] border border-[#2a2a2a] rounded-xl overflow-hidden">
            <h2 class="text-lg font-bold text-white px-4 py-3 border-b border-[#2a2a2a] bg-[#0f0f0f]">Nedavni rezultati — {{ \App\Support\LeagueRoute::title($slug, $league->name) }}</h2>
            <ul class="divide-y divide-[#2a2a2a]">
                @foreach($seoRecent as $f)
                <li class="px-4 py-3 text-sm">
                    <span class="text-gray-500 text-xs mr-3">{{ \App\Support\MatchTime::local($f['kick_off'])->format('d.m.Y') }}</span>
                    @if($f['match_url'])<a href="{{ $f['match_url'] }}" class="text-white font-semibold hover:text-[#CCFF00]">@endif
                    {{ $f['home_team_name'] }} {{ $f['score_home'] ?? '–' }}–{{ $f['score_away'] ?? '–' }} {{ $f['away_team_name'] }}
                    @if(($f['status_short'] ?? '') === 'AWD') (službeni rezultat) @endif
                    @if($f['match_url'])</a>@endif
                    <span class="block mt-1 ml-0 md:ml-24 text-xs text-[#CCFF00]">
                        @if($f['home_team_slug'])<a href="/tim/{{ $f['home_team_slug'] }}" class="hover:underline mr-3">{{ $f['home_team_name'] }}</a>@endif
                        @if($f['away_team_slug'])<a href="/tim/{{ $f['away_team_slug'] }}" class="hover:underline">{{ $f['away_team_name'] }}</a>@endif
                    </span>
                </li>
                @endforeach
            </ul>
        </section>
        @endif

        {{-- Available participating teams from real standings data --}}
        @if(!isset($seasonStandings) && !empty($seoStandings))
        <section class="bg-[#111] border border-[#2a2a2a] rounded-xl p-4">
            <h2 class="text-lg font-bold text-white mb-3">Ekipe u poretku</h2>
            <div class="flex flex-wrap gap-2">
                @foreach($seoStandings as $row)
                    @if(!empty($row['team_slug']))
                    <a href="/tim/{{ $row['team_slug'] }}" class="px-3 py-1.5 rounded-full bg-[#1a1a1a] text-sm text-gray-200 hover:text-[#CCFF00]">{{ $row['team_name'] }}</a>
                    @endif
                @endforeach
            </div>
        </section>
        @endif

        {{-- D) Upcoming fixtures --}}
        @if(!empty($seoUpcoming) || (!empty($regionalLeague) && empty($regionalArchive) && empty($leagueRound['hasPending'])))
        <section class="bg-[#111] border border-[#2a2a2a] rounded-xl overflow-hidden">
            <h2 class="text-lg font-bold text-white px-4 py-3 border-b border-[#2a2a2a] bg-[#0f0f0f]">
                Naredne utakmice — {{ \App\Support\LeagueRoute::title($slug, $league->name) }}
            </h2>
            @if(empty($seoUpcoming))
                <p class="px-4 py-3 text-sm text-gray-400">Trenutačno nemamo potvrđene termine sljedećih utakmica.</p>
            @else
            <ul class="divide-y divide-[#2a2a2a]">
                @foreach($seoUpcoming as $i => $f)
                <li class="flex items-center gap-4 px-4 py-3 {{ $i % 2 === 0 ? 'bg-[#0f0f0f]' : 'bg-[#161616]' }}">
                    <span class="text-gray-500 text-xs w-24 flex-shrink-0">
                        {{ \App\Support\MatchTime::local($f['kick_off'])->format(($f['status_short'] ?? '') === 'TBD' ? 'd.m.Y' : 'd.m.Y H:i') }}
                        @if(($f['status_short'] ?? '') === 'TBD') · Nepotvrđeno @endif
                    </span>
                    <span class="text-sm text-white font-semibold">
                        @if(!empty($f['match_url']))
                            <a href="{{ $f['match_url'] }}" class="hover:text-[#CCFF00] transition">{{ $f['home_team_name'] }} – {{ $f['away_team_name'] }}</a>
                        @else
                        @if($f['home_team_slug'])
                            <a href="/tim/{{ $f['home_team_slug'] }}" class="hover:text-[#CCFF00] transition">{{ $f['home_team_name'] }}</a>
                        @else
                            {{ $f['home_team_name'] }}
                        @endif
                        <span class="text-gray-500 mx-2">vs</span>
                        @if($f['away_team_slug'])
                            <a href="/tim/{{ $f['away_team_slug'] }}" class="hover:text-[#CCFF00] transition">{{ $f['away_team_name'] }}</a>
                        @else
                            {{ $f['away_team_name'] }}
                        @endif
                        @endif
                    </span>
                </li>
                @endforeach
            </ul>
            @endif
        </section>
        @endif

    </div>
    {{-- END SEO CONTENT BLOCKS --}}
    @endif
    @endif
</div>
