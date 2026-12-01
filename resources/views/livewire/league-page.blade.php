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
<div>
    {{-- League header --}}
    <div class="flex items-center gap-3 mb-5">
        @if($league->logo_url)
            <img src="{{ $league->logo_url }}" class="w-10 h-10 object-contain" alt="{{ $league->name }}" loading="lazy">
        @endif
        <div>
            @if(isset($seasonStandings))
                <h1 class="text-2xl font-black text-white">{{ $tableDisplay['title'] }}</h1>
                <p class="text-gray-400 text-sm">{{ $tableDisplay['subtitle'] }} @if(($headingSeason ?? $seasonLabel) !== \App\Support\LeagueSeason::FALLBACK) · Sezona {{ $headingSeason ?? $seasonLabel }} @endif</p>
            @else
                <h1 class="text-2xl font-black text-white">{{ $seoH1 }}</h1>
                <p class="text-gray-500 text-sm">{{ $league->country }}</p>
            @endif
        </div>
    </div>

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
        <p class="text-gray-400 text-sm mb-3">{{ $knownSeason ? 'Sezona prema evidentiranim utakmicama: '.$seasonLabel.'. Odabir prema terminima u posljednjih 45 dana, ne potvrda službene aktuelne sezone. Druge sezone nisu uključene.' : 'Aktuelna sezona nije potvrđena: nema evidentiranih termina u posljednjih 45 dana do sada. Samo budući ili stariji zapisi nisu potvrda aktuelne sezone; arhivske tablice nisu prikazane kao aktuelne.' }}</p>
        <a href="#{{ $tableAnchor }}" class="inline-flex text-[#CCFF00] text-sm font-semibold mb-4 hover:underline">Tablica HNL — {{ $tableSeason }}</a>
        @if(\App\Support\LeagueScorerData::available($slug, $league))
            <a href="{{ route('league.scorers', $slug) }}" class="ml-4 inline-flex text-sm font-semibold text-[#CCFF00] hover:underline">Strijelci HNL-a</a>
        @endif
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
                                    @if(in_array($f['status_short'], ['FT', 'AET', 'PEN']) && !$f['result'])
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
                            <p class="px-4 pb-3 text-gray-400 text-xs">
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
            <section id="{{ $tableAnchor }}" tabindex="-1" class="bg-[#111] border border-[#2a2a2a] rounded-xl p-4">
                <h2 class="text-lg font-bold text-white mb-3">{{ $archive ? 'Konačna tablica HNL' : 'Tablica HNL' }} — {{ $tableSeason }}</h2>
                @if(($hnlTable['hasArchive'] ?? false) || $archive)
                    <nav aria-label="Odabir sezone" class="flex flex-wrap items-center gap-3 mb-3 text-sm">
                        <span class="text-gray-400">Sezona</span>
                        <a href="{{ route('league.page', ['slug' => 'hnl']) }}#{{ $currentTableAnchor }}" @if(!$archive) aria-current="true" @endif class="{{ $archive ? 'text-[#CCFF00]' : 'text-white font-bold' }} hover:underline">{{ $knownSeason ? $seasonLabel : 'Aktualna sezona' }}</a>
                        @if($hnlTable['hasArchive'])
                            <a href="{{ $hnlTable['archiveUrl'] }}#tablica-{{ str_replace('/', '-', $hnlTable['archiveLabel']) }}" @if($archive) aria-current="true" @endif class="{{ $archive ? 'text-white font-bold' : 'text-[#CCFF00]' }} hover:underline">{{ $hnlTable['archiveLabel'] }} · konačna tablica</a>
                        @endif
                    </nav>
                @endif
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
                            Zadnja provjera podataka <time datetime="{{ $hnlFreshness['validatedAt']->toIso8601String() }}">{{ \App\Support\MatchTime::local($hnlFreshness['validatedAt'])->format('d.m.Y. H:i T') }}</time>.
                            Najstarija izvorna izmjena među klubovima {{ \App\Support\MatchTime::local($hnlFreshness['sourceAt'])->format('d.m.Y. H:i T') }}.
                        @endif
                        <a href="https://hnl.hr/supersport-hnl/ljestvica/" class="text-[#CCFF00] hover:underline">Službena ljestvica SuperSport HNL-a</a>
                    </p>
                    @endif
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-gray-300">
                            <caption class="text-left mb-3">@if($venue !== 'overall') {{ $venueLabels[$venue] }} · @endif U: utakmice · P/N/I: pobjede/neriješeno/izgubljeno · G: golovi · GR: razlika · B: bodovi</caption>
                            <thead><tr><th scope="col">#</th><th scope="col" class="text-left">Klub</th><th scope="col">U</th><th scope="col">P/N/I</th><th scope="col">G</th><th scope="col">GR</th><th scope="col">B</th></tr></thead>
                            <tbody>
                                @foreach($tableRows as $row)
                                    <tr class="border-b border-[#2a2a2a]">
                                        <td class="py-3">{{ $row['rank'] ?? '–' }}</td>
                                        <th scope="row" class="text-left py-3">@if($row['team_slug'])<a href="/tim/{{ $row['team_slug'] }}" class="hover:text-[#CCFF00]">{{ $row['team_name'] }}</a>@else{{ $row['team_name'] }}@endif</th>
                                        <td class="text-center">{{ $row['played'] ?? '–' }}</td><td class="text-center">{{ $row['win'] ?? '–' }}/{{ $row['draw'] ?? '–' }}/{{ $row['lose'] ?? '–' }}</td><td class="text-center">{{ $row['goals_for'] ?? '–' }}:{{ $row['goals_against'] ?? '–' }}</td><td class="text-center">{{ $row['goal_diff'] ?? '–' }}</td><td class="text-center font-bold text-white">{{ $row['points'] ?? '–' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($showFreshness)
                    <p class="text-gray-400 text-xs mt-3">
                        @if($hnlFreshness['oldest'])
                            Zadnja zabilježena izmjena: {{ \App\Support\MatchTime::local($hnlFreshness['oldest'])->format('d.m.Y H:i T') }}@if($hnlFreshness['oldest']->ne($hnlFreshness['newest'])) – {{ \App\Support\MatchTime::local($hnlFreshness['newest'])->format('d.m.Y H:i T') }}@endif.
                        @endif
                        @if($hnlFreshness['missing']) Vrijeme zadnje izmjene nije dostupno za sve zapise.@endif
                        @if($hnlFreshness['stale']) Podaci možda nisu ažurni.@endif
                    </p>
                    @endif
                @endif
            </section>
            <p class="text-gray-400 text-sm">{{ $seoDescription }}</p>
        </div>
    @else
    @if(isset($seasonStandings))
        <nav aria-label="Sadržaj lige" class="flex flex-wrap gap-5 mb-4 text-sm font-semibold text-[#CCFF00]">
            <a href="#tablica" class="hover:underline">Tablica</a>
            <a href="#utakmice" class="hover:underline">Utakmice</a>
            @if(in_array($slug, ['premijer-liga-bih', 'la-liga', 'premier-league'], true))
                <a href="{{ route('league.schedule', ['slug' => $slug]) }}" class="hover:underline">Raspored</a>
                @if(!empty($tableArchiveUrl))
                    @if($showTableArchive ?? false)
                        <a href="{{ route('league.page', ['slug' => $slug]) }}#tablica" class="hover:underline">Aktualna tablica</a>
                    @else
                        <a href="{{ $tableArchiveUrl }}#tablica" class="hover:underline">Konačna tablica 2025/26</a>
                    @endif
                @endif
            @elseif(!empty($regionalLeague) || $slug === 'superliga-srbija')
                <a href="{{ route('league.schedule', ['slug' => $slug]) }}" class="hover:underline">Raspored</a>
            @endif
            @if(in_array($slug, ['snl', 'superliga-srbija'], true) && !empty($tableArchiveUrl))
                <a href="{{ $regionalArchive ? route('league.page', $slug) : $tableArchiveUrl }}" class="hover:underline">{{ $regionalArchive ? 'Aktualna sezona' : 'Arhiva 2025/26' }}</a>
            @endif
            @if(empty($regionalArchive) && \App\Support\LeagueScorerData::available($slug, $league))
                <a href="{{ route('league.scorers', ['slug' => $slug]) }}" class="hover:underline">Strijelci</a>
            @endif
        </nav>
        @include('livewire.season-standings')
    @else
    {{-- View toggle: Utakmice / Tablica --}}
    <div class="flex gap-2 mb-4">
        <button wire:click="setView('fixtures')" class="px-4 py-2 rounded-lg text-sm font-bold transition cursor-pointer {{ $view === 'fixtures' ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-400 hover:text-white border border-[#2a2a2a]' }}">
            ⚽ Utakmice
        </button>
        <button wire:click="setView('standings')" class="px-4 py-2 rounded-lg text-sm font-bold transition cursor-pointer {{ $view === 'standings' ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-400 hover:text-white border border-[#2a2a2a]' }}">
            📊 Tablica
        </button>
    </div>
    @endif

    {{-- FIXTURES VIEW --}}
    @if(isset($seasonStandings) || $view === 'fixtures')
        @if(isset($seasonStandings))
            <h2 id="utakmice" tabindex="-1" class="text-lg font-bold text-white mb-3">Utakmice</h2>
        @endif
        @if(!empty($leagueRound))
            @include('livewire.partials.league-round', ['season' => $seasonLabel])
        @endif
        <div class="flex gap-2 mb-4">
            <button wire:click="setTab('yesterday')" class="px-3 py-1.5 rounded-lg text-sm font-semibold transition cursor-pointer {{ $tab === 'yesterday' ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-400 hover:text-white border border-[#2a2a2a]' }}">Jucer</button>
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
                            <span class="text-gray-500 text-xs font-medium">FT</span>
                        @else
                            <span class="text-gray-500 text-xs">{{ isset($fixture['kick_off']) ? \App\Support\MatchTime::local($fixture['kick_off'])->format('H:i') : '--:--' }}</span>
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
    @endif

    {{-- STANDINGS VIEW --}}
    @if(!isset($seasonStandings) && $view === 'standings')
        @if(empty($standings))
            <div class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl p-12 text-center">
                <p class="text-gray-400 text-lg font-semibold">Tablica nije dostupna.</p>
            </div>
        @else
            <div class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl overflow-hidden">
                @if(isset($standings[0]['season']))
                    <h2 class="px-3 py-2 text-sm font-bold text-white">Tablica {{ \App\Support\LeagueSeason::format($standings[0]['season']) }}</h2>
                @endif
                {{-- Header --}}
                <div class="grid grid-cols-12 px-3 py-2 text-xs font-bold text-gray-500 uppercase tracking-wider border-b border-[#2a2a2a]">
                    <div class="col-span-1 text-center">#</div>
                    <div class="col-span-5">Klub</div>
                    <div class="col-span-1 text-center">U</div>
                    <div class="col-span-1 text-center">P</div>
                    <div class="col-span-1 text-center">N</div>
                    <div class="col-span-1 text-center">I</div>
                    <div class="col-span-1 text-center">GR</div>
                    <div class="col-span-1 text-center font-black text-white">BOD</div>
                </div>
                @foreach($standings as $i => $row)
                @php
                    $desc = strtolower($row['description'] ?? '');
                    $rowColor = match(true) {
                        str_contains($desc, 'champions league') => 'border-l-2 border-blue-500',
                        str_contains($desc, 'europa league') => 'border-l-2 border-orange-500',
                        str_contains($desc, 'conference') => 'border-l-2 border-green-500',
                        str_contains($desc, 'relegation') => 'border-l-2 border-red-500',
                        default => ''
                    };
                @endphp
                <div class="grid grid-cols-12 px-3 py-2.5 {{ $rowColor }} {{ $i % 2 === 0 ? 'bg-[#0f0f0f]' : 'bg-[#161616]' }} border-b border-[#2a2a2a] last:border-0 items-center">
                    <div class="col-span-1 text-center text-sm text-gray-400 font-bold">{{ $row['rank'] }}</div>
                    <div class="col-span-5 flex items-center gap-2">
                        @if($row['team_logo'])
                            <img src="{{ $row['team_logo'] }}" class="w-5 h-5 object-contain flex-shrink-0" alt="" loading="lazy">
                        @endif
                        @if($row['team_slug'])<a href="/tim/{{ $row['team_slug'] }}" class="text-sm font-semibold text-white hover:text-[#CCFF00] transition truncate">{{ $row['team_name'] }}</a>@else<span class="text-sm font-semibold text-white">{{ $row['team_name'] }}</span>@endif
                    </div>
                    <div class="col-span-1 text-center text-sm text-gray-400">{{ $row['played'] }}</div>
                    <div class="col-span-1 text-center text-sm text-gray-400">{{ $row['win'] }}</div>
                    <div class="col-span-1 text-center text-sm text-gray-400">{{ $row['draw'] }}</div>
                    <div class="col-span-1 text-center text-sm text-gray-400">{{ $row['lose'] }}</div>
                    <div class="col-span-1 text-center text-sm text-gray-400">{{ $row['goal_diff'] > 0 ? '+' . $row['goal_diff'] : $row['goal_diff'] }}</div>
                    <div class="col-span-1 text-center text-sm font-black text-white">{{ $row['points'] }}</div>
                </div>
                @endforeach
            </div>
            {{-- Legend --}}
            <div class="flex flex-wrap gap-4 mt-3 text-xs text-gray-500">
                <span><span class="inline-block w-2 h-2 bg-blue-500 rounded-sm mr-1"></span>Champions League</span>
                <span><span class="inline-block w-2 h-2 bg-orange-500 rounded-sm mr-1"></span>Europa League</span>
                <span><span class="inline-block w-2 h-2 bg-green-500 rounded-sm mr-1"></span>Conference League</span>
                <span><span class="inline-block w-2 h-2 bg-red-500 rounded-sm mr-1"></span>Ispadanje</span>
            </div>
        @endif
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
            <h2 class="text-lg font-bold text-white px-4 py-3 border-b border-[#2a2a2a] bg-[#0f0f0f]">Nedavni rezultati — {{ $regionalLeague['title'] ?? $league->name }}</h2>
            <ul class="divide-y divide-[#2a2a2a]">
                @foreach($seoRecent as $f)
                <li class="px-4 py-3 text-sm">
                    <span class="text-gray-500 text-xs mr-3">{{ \App\Support\MatchTime::local($f['kick_off'])->format('d.m.Y') }}</span>
                    @if($f['match_url'])<a href="{{ $f['match_url'] }}" class="text-white font-semibold hover:text-[#CCFF00]">@endif
                    {{ $f['home_team_name'] }} {{ $f['score_home'] ?? '–' }}–{{ $f['score_away'] ?? '–' }} {{ $f['away_team_name'] }}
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
                Naredne utakmice — {{ $regionalLeague['title'] ?? $league->name }}
            </h2>
            @if(empty($seoUpcoming))
                <p class="px-4 py-3 text-sm text-gray-400">Trenutačno nemamo potvrđene termine sljedećih utakmica.</p>
            @else
            <ul class="divide-y divide-[#2a2a2a]">
                @foreach($seoUpcoming as $i => $f)
                <li class="flex items-center gap-4 px-4 py-3 {{ $i % 2 === 0 ? 'bg-[#0f0f0f]' : 'bg-[#161616]' }}">
                    <span class="text-gray-500 text-xs w-24 flex-shrink-0">
                        {{ \App\Support\MatchTime::local($f['kick_off'])->format('d.m.Y H:i') }}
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
</div>
