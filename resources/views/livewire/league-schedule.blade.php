<div class="league-centre space-y-4">
    @include('livewire.partials.league-header', [
        'pageName' => $resultsOnly ? 'Rezultati' : 'Raspored',
        'heading' => $leagueName,
        'displaySeason' => $season,
    ])
    <p class="league-context">
        @if(!$seasonAvailable)
            {{ $season }} · Podaci za aktualnu sezonu još nisu potvrđeni.
        @elseif($archive)
            Arhiva · Posljednji dostupni rezultati za sezonu {{ $season }}.
        @elseif(!$resultsOnly)
            Lokalno vrijeme u {{ match ($slug) { 'premijer-liga-bih', 'prva-liga-fbih', 'prva-liga-rs' => 'Sarajevu', 'prva-liga-srbija', 'superliga-srbija' => 'Beogradu', 'snl' => 'Ljubljani', default => 'Zagrebu' } }}.
            @if($upcomingFixtures)
                Termini budućih utakmica mogu se promijeniti.
            @endif
        @endif
    </p>

    @if(!empty($leagueRound))
        @include('livewire.partials.league-round')
    @endif

    {{-- UPCOMING FIXTURES --}}
    @if(!$resultsOnly && $seasonAvailable && !$archive && (!empty($upcomingFixtures) || empty($leagueRound['hasPending'])))
    <section class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl overflow-hidden">
        <h2 class="text-base font-bold text-white px-4 py-3 border-b border-[#2a2a2a] bg-[#0f0f0f]">
            Sljedeće utakmice
        </h2>
        @if(empty($upcomingFixtures))
            <p class="text-gray-500 text-sm px-4 py-6">{{ empty($regionalLeague) ? 'Nema zakazanih utakmica.' : 'Trenutačno nemamo potvrđene termine sljedećih utakmica.' }}</p>
        @elseif(in_array($slug, ['prva-liga-fbih', 'prva-liga-rs'], true))
            @foreach(collect($upcomingFixtures)->groupBy('round') as $round => $matches)
                @php
                    $firstDate = \App\Support\MatchTime::local($matches->first()['kick_off'])->format('d.m.Y.');
                    $lastDate = \App\Support\MatchTime::local($matches->last()['kick_off'])->format('d.m.Y.');
                @endphp
                <details data-schedule-round="{{ $round }}" class="border-b border-[#2a2a2a]" @if($loop->first) open @endif>
                    <summary class="cursor-pointer px-4 py-3 font-semibold">
                        {{ preg_replace('/^(?:Regular Season|FBiH|RS) - (\d+)$/', '$1. kolo', $round ?: 'Ostale utakmice') }}
                        · {{ $firstDate === $lastDate ? $firstDate : $firstDate.' – '.$lastDate }}
                    </summary>
                    <div class="divide-y divide-[#2a2a2a]">
                        @include('livewire.partials.league-matches', ['matches' => $matches, 'hideRound' => true])
                    </div>
                </details>
            @endforeach
        @elseif(count($upcomingFixtures) > 20)
            @foreach(collect($upcomingFixtures)->groupBy(fn ($match) => \App\Support\MatchTime::local($match['kick_off'])->format('m.Y.')) as $month => $matches)
                <details class="border-b border-[#2a2a2a]" @if($loop->first) open @endif>
                    <summary class="cursor-pointer px-4 py-3 font-semibold">{{ $month }} ({{ $matches->count() }})</summary>
                    <div class="divide-y divide-[#2a2a2a]">
                        @include('livewire.partials.league-matches', ['matches' => $matches])
                    </div>
                </details>
            @endforeach
        @else
            <div class="divide-y divide-[#2a2a2a]">
                @include('livewire.partials.league-matches', ['matches' => $upcomingFixtures])
            </div>
        @endif
    </section>
    @endif

    {{-- RECENT FIXTURES --}}
    @if($seasonAvailable)
    <section class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl overflow-hidden">
        <h2 class="text-base font-bold text-white px-4 py-3 border-b border-[#2a2a2a] bg-[#0f0f0f]">
            {{ $archive ? 'Arhivski rezultati' : ($resultsOnly ? 'Rezultati' : 'Prethodne utakmice') }}
        </h2>
        @if(empty($recentFixtures))
            <p class="text-gray-500 text-sm px-4 py-6">{{ empty($regionalLeague) ? 'Nema odigranih utakmica.' : 'Trenutačno nemamo potvrđene rezultate za prikaz.' }}</p>
        @else
            @if($resultsOnly && $roundLinks)
                <nav class="result-rounds" aria-label="Odabir kola">
                    @if(isset($roundLinks[$activeRound - 1]))
                        <a rel="prev" href="{{ $roundLinks[$activeRound - 1]['query'] }}" aria-label="Prikaži {{ $roundLinks[$activeRound - 1]['label'] }}">←</a>
                    @else
                        <span aria-hidden="true">←</span>
                    @endif
                    @if(count($roundLinks) > 1)
                        <details>
                            <summary>{{ $roundLinks[$activeRound]['label'] }}</summary>
                            <div>
                                @foreach($roundLinks as $i => $item)
                                    <a href="{{ $item['query'] }}" @if($i === $activeRound) aria-current="page" @endif>{{ $item['label'] }}</a>
                                @endforeach
                            </div>
                        </details>
                    @else
                        <strong>{{ $roundLinks[$activeRound]['label'] }}</strong>
                    @endif
                    @if(isset($roundLinks[$activeRound + 1]))
                        <a rel="next" href="{{ $roundLinks[$activeRound + 1]['query'] }}" aria-label="Prikaži {{ $roundLinks[$activeRound + 1]['label'] }}">→</a>
                    @else
                        <span aria-hidden="true">→</span>
                    @endif
                </nav>
            @endif
            <div class="divide-y divide-[#2a2a2a]">
                @php($compactHistory = !$resultsOnly && !$upcomingFixtures && empty($leagueRound['hasPending']) && $slug !== 'hnl' && count($recentFixtures) > 5)
                @include('livewire.partials.league-matches', ['matches' => $compactHistory ? array_slice($recentFixtures, 0, 5) : $recentFixtures, 'hideRound' => $resultsOnly])
                @if($compactHistory)
                    <a class="block px-4 py-3 text-sm text-[#CCFF00] hover:underline" href="/liga/{{ $slug }}/raspored?prikaz=rezultati">Svi dostupni rezultati</a>
                @endif
            </div>
        @endif
    </section>
    @endif

    @if($resultsOnly && count($roundLinks) > 1)
        <nav class="league-pager" aria-label="Stranice rezultata">
            @if(isset($roundLinks[$activeRound - 1]))<a href="{{ $roundLinks[$activeRound - 1]['query'] }}">← {{ str_contains($roundLinks[$activeRound]['query'], 'stranica=') ? 'Noviji rezultati' : $roundLinks[$activeRound - 1]['label'] }}</a>@endif
            @if(isset($roundLinks[$activeRound + 1]))<a class="ml-auto" href="{{ $roundLinks[$activeRound + 1]['query'] }}">{{ str_contains($roundLinks[$activeRound + 1]['query'], 'stranica=') ? 'Stariji rezultati' : $roundLinks[$activeRound + 1]['label'] }} →</a>@endif
        </nav>
    @endif

    {{-- BACK LINK --}}
    <div class="text-center">
        @if(!empty($regionalLeague) && (empty($upcomingFixtures) || empty($recentFixtures)))
            <a href="{{ $regionalLeague['source'] }}" class="block mb-3 text-sm text-[#CCFF00] hover:underline">{{ $regionalLeague['sourceLabel'] }}</a>
        @endif
        @if(\App\Support\LeagueRoute::hasHub($slug))
        <a href="/liga/{{ $slug }}" class="inline-flex items-center gap-2 text-[#CCFF00] hover:underline text-sm font-semibold">
            ← Natrag na {{ $leagueName }} rezultate
        </a>
        @endif
    </div>

</div>
