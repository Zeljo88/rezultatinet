<div>
    {{-- Team header --}}
    <div class="flex items-center gap-4 mb-6">
        @if($team->logo_url)
            <img src="{{ $team->logo_url }}" class="w-16 h-16 object-contain" alt="{{ $team->name }}" loading="lazy">
        @endif
        <div>
            <h1 class="text-2xl font-black text-white">{{ $teamName }} — Rezultati i Statistike</h1>
            @if($teamName !== $team->name)
                <p class="text-gray-400 text-sm mt-0.5">Prva liga Srbije 2026/27 · U evidenciji i kao {{ $team->name }}</p>
            @else
                <p class="text-gray-500 text-sm mt-0.5">Rezultati i raspored</p>
            @endif
        </div>
    </div>

    @if($summary ?? null)
        @php
            $hnl = $summary['slug'] === 'hnl';
            $heading = $hnl ? 'hnl-klub' : 'liga-klub';
            $next = $summary['next'];
        @endphp
        <section aria-labelledby="{{ $heading }}" data-club-league="{{ $summary['slug'] }}" class="mb-6 rounded-xl border border-[#2a2a2a] bg-[#111] p-4">
            <h2 id="{{ $heading }}" class="text-lg font-bold text-white">{{ $summary['name'] }} {{ $summary['season'] }}</h2>
            <div class="grid gap-4 sm:grid-cols-2 my-4">
                <div>
                    <h3 class="text-sm font-semibold text-gray-300 mb-1">{{ $hnl ? 'Sljedeća utakmica HNL-a' : 'Sljedeća ligaška utakmica' }}</h3>
                    @if($next)
                        @php $kickoff = \App\Support\MatchTime::local($next['kick_off']); @endphp
                        <a href="{{ route('match.detail', $next['id']) }}" class="font-semibold text-[#CCFF00] hover:underline">{{ $next['home_team_name'] }} – {{ $next['away_team_name'] }}</a>
                        <p class="text-sm text-gray-400 mt-1"><time datetime="{{ $kickoff->toIso8601String() }}">{{ $kickoff->format('d.m.Y. H:i') }}</time> po zagrebačkom vremenu</p>
                    @else
                        <p class="text-sm text-gray-400">{{ $hnl ? 'Trenutačno nema potvrđene sljedeće utakmice HNL-a.' : 'Trenutačno nema potvrđene sljedeće ligaške utakmice.' }}</p>
                    @endif
                    <a href="{{ route('league.schedule', $summary['slug']) }}" class="text-sm text-[#CCFF00] hover:underline">Raspored lige</a>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-300 mb-1">{{ $hnl ? 'Poredak u HNL-u' : 'Poredak u ligi' }}</h3>
                    @include('partials.club-standing', ['linkText' => $hnl ? 'Cijela tablica HNL-a' : 'Cijela tablica'])
                </div>
            </div>
            @if($summary['venues'])
                <table data-club-venues class="w-full text-sm text-center text-white mb-4">
                    <caption class="text-left text-gray-300 font-semibold mb-1">Učinak kod kuće i u gostima</caption>
                    <thead class="text-gray-400">
                        <tr>
                            <th scope="col" class="text-left">Teren</th>
                            @foreach(['U' => 'Utakmice', 'P' => 'Pobjede', 'N' => 'Neriješeno', 'I' => 'Izgubljeno'] as $short => $label)
                                <th scope="col"><abbr title="{{ $label }}">{{ $short }}</abbr></th>
                            @endforeach
                            <th scope="col">Golovi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($summary['venues'] as $venue => $row)
                            <tr class="border-t border-[#2a2a2a]">
                                <th scope="row" class="text-left py-2">{{ $venue === 'home' ? 'Doma' : 'U gostima' }}</th>
                                <td>{{ $row['played'] }}</td><td>{{ $row['win'] }}</td>
                                <td>{{ $row['draw'] }}</td><td>{{ $row['lose'] }}</td>
                                <td>{{ $row['goals_for'] }}–{{ $row['goals_against'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            <h3 class="text-sm font-semibold text-gray-300 mb-1">{{ $hnl ? 'Posljednjih pet rezultata u HNL-u' : 'Posljednjih pet ligaških rezultata' }}</h3>
            <ul class="divide-y divide-[#2a2a2a]">
                @forelse($summary['results'] as $result)
                    @php $kickoff = \App\Support\MatchTime::local($result['kick_off']); @endphp
                    <li>
                        <a href="{{ $result['match_url'] }}" class="flex flex-wrap items-baseline justify-between gap-x-4 py-2 text-sm text-white hover:text-[#CCFF00]">
                            <span>{{ $result['home_team_name'] }} <strong>{{ $result['score_home'] }}–{{ $result['score_away'] }}</strong> {{ $result['away_team_name'] }}
                                @if(in_array($result['status_short'], ['AWD', 'WO'], true)) (službeni rezultat) @endif
                            </span>
                            <time class="text-xs text-gray-400" datetime="{{ $kickoff->toIso8601String() }}">{{ $kickoff->format('d.m.Y.') }}</time>
                        </a>
                    </li>
                @empty
                    <li class="text-sm text-gray-400 py-2">Još nema dostupnih ligaških rezultata za ovu sezonu.</li>
                @endforelse
            </ul>
            @if($summary['scorers'])
                <h3 class="text-sm font-semibold text-gray-300 mt-4 mb-1">Klupski strijelci na ligaškoj ljestvici</h3>
                <p data-club-scorers class="text-sm text-white">
                    @foreach($summary['scorers'] as $player)
                        <span>{{ $player['name'] }} ({{ $player['value'] }})</span>{{ $loop->last ? '' : ' · ' }}
                    @endforeach
                </p>
                <a href="{{ route('league.scorers', $summary['slug']) }}" class="text-sm text-[#CCFF00] hover:underline">Strijelci lige</a>
            @endif
        </section>
        <h2 class="text-lg font-bold text-white mb-3">Sva natjecanja</h2>
    @endif

    {{-- Tabs --}}
    <div class="flex gap-2 mb-4">
        <button wire:click="setTab('results')" class="px-4 py-2 rounded-lg text-sm font-bold transition cursor-pointer {{ $tab === 'results' ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-400 hover:text-white border border-[#2a2a2a]' }}">
            📋 Rezultati
        </button>
        <button wire:click="setTab('upcoming')" class="px-4 py-2 rounded-lg text-sm font-bold transition cursor-pointer {{ $tab === 'upcoming' ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-gray-400 hover:text-white border border-[#2a2a2a]' }}">
            📅 Raspored
        </button>
    </div>

    @php $list = $tab === 'results' ? $fixtures : $upcoming; @endphp

    @if(empty($list))
        <div class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl p-12 text-center">
            <div class="text-5xl mb-3">⚽</div>
            <p class="text-gray-400">Nema podataka.</p>
        </div>
    @else
        <div class="border border-[#2a2a2a] rounded-xl overflow-hidden">
            @foreach($list as $i => $fixture)
            @php
                $resultColor = match($fixture['result'] ?? null) {
                    'W' => 'border-l-2 border-green-500',
                    'D' => 'border-l-2 border-yellow-500',
                    'L' => 'border-l-2 border-red-500',
                    default => ''
                };
            @endphp
            <a href="{{ $fixture['match_url'] ?? '/utakmica/'.$fixture['id'] }}"
               class="flex flex-wrap items-center px-3 py-3 hover:bg-[#222] transition border-b border-[#2a2a2a] last:border-0 cursor-pointer {{ $resultColor }} {{ $i % 2 === 0 ? 'bg-[#0f0f0f]' : 'bg-[#161616]' }}">
                <div class="w-10 text-center flex-shrink-0">
                    @if($fixture['result'])
                        <span class="text-xs font-black {{ $fixture['result'] === 'W' ? 'text-green-400' : ($fixture['result'] === 'D' ? 'text-yellow-400' : 'text-red-400') }}">
                            {{ $fixture['result'] }}
                        </span>
                    @else
                        <span class="text-gray-500 text-xs">{{ ($fixture['status_short'] ?? '') === 'TBD' ? 'Satnica nije potvrđena' : \App\Support\MatchTime::local($fixture['kick_off'])->format('H:i') }}</span>
                    @endif
                </div>
                <div class="w-28 flex-shrink-0 px-2">
                    <div class="text-[10px] text-gray-500 truncate">{{ $fixture['league_name'] }}</div>
                    <div class="text-[10px] text-gray-600">{{ \App\Support\MatchTime::local($fixture['kick_off'])->format('d.m.Y') }}</div>
                    @if(($fixture['status_short'] ?? '') === 'AWD')<div class="text-xs text-gray-400">Službeno</div>@endif
                </div>
                <div class="w-full sm:flex-1 flex items-center px-2">
                    <div class="flex-1 min-w-0 flex items-center justify-end gap-2 pr-3">
                        @if($fixture['home_team_logo'])
                            <img src="{{ $fixture['home_team_logo'] }}" class="w-5 h-5 object-contain" alt="" loading="lazy">
                        @endif
                        <span class="text-sm font-semibold break-words min-w-0 {{ $fixture['is_home'] ? 'text-white' : 'text-gray-400' }}">{{ $fixture['home_team_name'] }}</span>
                    </div>
                    <div class="flex items-center gap-1 min-w-[60px] justify-center">
                        @if($fixture['is_ft'])
                            <span class="text-lg font-black text-white">{{ $fixture['score_home'] ?? '?' }}</span>
                            <span class="text-gray-500 text-sm">-</span>
                            <span class="text-lg font-black text-white">{{ $fixture['score_away'] ?? '?' }}</span>
                        @else
                            <span class="text-gray-500 text-sm font-bold">vs</span>
                        @endif
                    </div>
                    <div class="flex-1 min-w-0 flex items-center gap-2 pl-3">
                        @if($fixture['away_team_logo'])
                            <img src="{{ $fixture['away_team_logo'] }}" class="w-5 h-5 object-contain" alt="" loading="lazy">
                        @endif
                        <span class="text-sm font-semibold {{ !$fixture['is_home'] ? 'text-white' : 'text-gray-400' }}">{{ $fixture['away_team_name'] }}</span>
                    </div>
                </div>
            </a>
            @endforeach
        </div>

        @if($tab === 'results')
        {{-- Form summary --}}
        @php
            $form = collect($list)->pluck('result')->filter()->values();
        @endphp
        @if($form->count() > 0)
        <div class="flex items-center gap-2 mt-3 px-1">
            <span class="text-xs text-gray-500">Forma:</span>
            @foreach($form->take(5) as $r)
                <span class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-black
                    {{ $r === 'W' ? 'bg-green-500 text-white' : ($r === 'D' ? 'bg-yellow-500 text-black' : 'bg-red-500 text-white') }}">
                    {{ $r }}
                </span>
            @endforeach
        </div>
        @endif
        @endif
    @endif
</div>
