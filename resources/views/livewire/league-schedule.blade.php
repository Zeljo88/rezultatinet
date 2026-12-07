<div class="league-centre space-y-4" data-round-page>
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
            @if($roundLinks)
                Termini budućih utakmica mogu se promijeniti.
            @endif
        @endif
    </p>

    @if($roundLinks)
        @include('livewire.partials.round-picker')
        @foreach($catchUps as $match)
            <a class="block text-sm text-[#CCFF00] hover:underline" href="{{ $match['query'] }}">
                Zaostala utakmica {{ $match['round'] }}. kola · {{ $match['kick_off']->format('d.m.Y. H:i') }} →
            </a>
        @endforeach
    @endif

    @if(!empty($leagueRound))
        @include('livewire.partials.league-round')
    @endif

    {{-- UPCOMING FIXTURES --}}
    @if(!$resultsOnly && $seasonAvailable && !$archive && (!$roundLinks || empty($leagueRound)))
    <section class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl overflow-hidden">
        <h2 class="text-base font-bold text-white px-4 py-3 border-b border-[#2a2a2a] bg-[#0f0f0f]">
            {{ $roundLinks && !str_starts_with($roundLinks[$activeRound]['key'], 'mjesec-') ? 'Utakmice kola' : 'Sljedeće utakmice' }}
        </h2>
        @if(empty($upcomingFixtures))
            <p class="text-gray-500 text-sm px-4 py-6">{{ empty($regionalLeague) ? 'Nema zakazanih utakmica.' : 'Trenutačno nemamo potvrđene termine sljedećih utakmica.' }}</p>
        @else
            <div class="divide-y divide-[#2a2a2a]">
                @include('livewire.partials.league-matches', ['matches' => $upcomingFixtures, 'hideRound' => true])
            </div>
        @endif
    </section>
    @endif

    {{-- RECENT FIXTURES --}}
    @if($seasonAvailable && ($resultsOnly || !$roundLinks || $recentFixtures))
    <section class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl overflow-hidden">
        <h2 class="text-base font-bold text-white px-4 py-3 border-b border-[#2a2a2a] bg-[#0f0f0f]">
            {{ $archive ? 'Arhivski rezultati' : ($resultsOnly ? 'Rezultati' : 'Prethodne utakmice') }}
        </h2>
        @if(empty($recentFixtures))
            <p class="text-gray-500 text-sm px-4 py-6">{{ empty($regionalLeague) ? 'Nema odigranih utakmica.' : 'Trenutačno nemamo potvrđene rezultate za prikaz.' }}</p>
        @else

            <div class="divide-y divide-[#2a2a2a]">
                @php($compactHistory = !$resultsOnly && count($recentFixtures) > 5)
                @include('livewire.partials.league-matches', ['matches' => $compactHistory ? array_slice($recentFixtures, 0, 5) : $recentFixtures, 'hideRound' => $resultsOnly])
                @if($compactHistory)
                    <a class="block px-4 py-3 text-sm text-[#CCFF00] hover:underline" href="/liga/{{ $slug }}/raspored?prikaz=rezultati">Svi dostupni rezultati</a>
                @endif
            </div>
        @endif
    </section>
    @endif

    @if(count($roundLinks) > 1)
        <nav class="league-pager" aria-label="Navigacija po kolima">
            @if(isset($roundLinks[$activeRound - 1]))<a href="{{ $roundLinks[$activeRound - 1]['query'] }}">← {{ str_contains($roundLinks[$activeRound]['query'], 'stranica=') ? 'Noviji rezultati' : $roundLinks[$activeRound - 1]['label'] }}</a>@endif
            @if(isset($roundLinks[$activeRound + 1]))<a class="ml-auto" href="{{ $roundLinks[$activeRound + 1]['query'] }}">{{ str_contains($roundLinks[$activeRound + 1]['query'], 'stranica=') ? 'Stariji rezultati' : $roundLinks[$activeRound + 1]['label'] }} →</a>@endif
        </nav>
    @endif

    @if(!$resultsOnly && $roundLinks && !$recentFixtures)
        <a class="block text-center text-sm text-[#CCFF00] hover:underline" href="/liga/{{ $slug }}/raspored?prikaz=rezultati">Rezultati po kolima</a>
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
