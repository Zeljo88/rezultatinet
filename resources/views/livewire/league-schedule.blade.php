<div class="max-w-4xl mx-auto px-4 py-6 space-y-6">

    {{-- BREADCRUMB NAV --}}
    <nav aria-label="breadcrumb" class="text-xs text-gray-500">
        <ol class="flex items-center gap-1.5 flex-wrap">
            <li><a href="/" class="hover:text-[#CCFF00] transition">Rezultati</a></li>
            <li class="text-gray-600">/</li>
            <li>
                <a href="/liga/{{ $slug }}" class="hover:text-[#CCFF00] transition">
                    @if($league->logo_url)
                        <img src="{{ $league->logo_url }}" alt="" class="inline w-4 h-4 object-contain mr-1 align-middle" loading="lazy">
                    @endif
                    {{ $regionalLeague['title'] ?? $league->name }}
                </a>
            </li>
            <li class="text-gray-600">/</li>
            <li class="text-white font-semibold">Raspored</li>
        </ol>
    </nav>

    {{-- PAGE HEADER --}}
    <div class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl p-5">
        <div class="flex items-center gap-3 mb-3">
            @if($league->logo_url)
                <img src="{{ $league->logo_url }}" alt="{{ $league->name }}" class="w-10 h-10 object-contain" loading="lazy">
            @endif
            <div>
                <h1 class="text-xl font-black text-white">
                    {{ $leagueName }} Raspored {{ $season }} @if($archive) · Arhiva @endif
                </h1>
                <p class="text-sm text-gray-400 mt-1">
                    @if(!$seasonAvailable)
                        Podaci za aktualnu sezonu još nisu potvrđeni.
                    @elseif($archive)
                        Posljednji dostupni rezultati za sezonu {{ $season }}.
                    @else
                        Sljedeće i prethodne utakmice · {{ $season }} · lokalno vrijeme u {{ $slug === 'premijer-liga-bih' ? 'Sarajevu' : 'Zagrebu' }}.
                    @endif
                </p>
            </div>
        </div>
        {{-- Sub-page navigation --}}
        <div class="flex flex-wrap gap-2 mt-3">
            <a href="/liga/{{ $slug }}" class="px-3 py-1.5 rounded-full text-xs font-semibold bg-[#2a2a2a] text-gray-300 hover:text-white transition">
                ⚽ Rezultati
            </a>
            @if(\App\Support\LeagueRoute::hasHub($slug))
            <a href="/liga/{{ $slug }}" class="px-3 py-1.5 rounded-full text-xs font-semibold bg-[#2a2a2a] text-gray-300 hover:text-white transition">
                📊 Tablica
            </a>
            @endif
            <span class="px-3 py-1.5 rounded-full text-xs font-semibold bg-[#CCFF00] text-black">
                📅 Raspored
            </span>
            @if(\App\Support\LeagueScorerData::available($slug, $league))
            <a href="/liga/{{ $slug }}/strijelci" class="px-3 py-1.5 rounded-full text-xs font-semibold bg-[#2a2a2a] text-gray-300 hover:text-white transition">
                🥅 Strijelci
            </a>
            @endif
        </div>
    </div>

    @if(!empty($leagueRound))
        @include('livewire.partials.league-round')
    @endif

    {{-- UPCOMING FIXTURES --}}
    @if($seasonAvailable && !$archive && (!empty($upcomingFixtures) || empty($leagueRound['hasPending'])))
    <section class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl overflow-hidden">
        <h2 class="text-base font-bold text-white px-4 py-3 border-b border-[#2a2a2a] bg-[#0f0f0f]">
            📅 Sljedeće utakmice
        </h2>
        @if(empty($upcomingFixtures))
            <p class="text-gray-500 text-sm px-4 py-6">{{ empty($regionalLeague) ? 'Nema zakazanih utakmica.' : 'Trenutačno nemamo potvrđene termine sljedećih utakmica.' }}</p>
        @else
            <div class="divide-y divide-[#2a2a2a]">
                @foreach($upcomingFixtures as $f)
                <a href="{{ $f['match_url'] }}" class="flex items-center gap-3 px-4 py-3 hover:bg-[#222] transition">
                    {{-- Date/time --}}
                    <div class="flex-shrink-0 w-20 text-center">
                        <div class="text-xs text-gray-500">{{ \App\Support\MatchTime::local($f['kick_off'])->format('d.m.Y') }}</div>
                        <div class="text-sm font-bold text-[#CCFF00]">{{ \App\Support\MatchTime::local($f['kick_off'])->format('H:i') }}</div>
                        @if($f['round'])
                            <div class="text-[10px] text-gray-600 truncate">{{ $f['round'] }}</div>
                        @endif
                    </div>

                    {{-- Home team --}}
                    <div class="flex-1 flex items-center justify-end gap-2 min-w-0">
                        <span class="text-sm font-semibold text-white truncate text-right">{{ $f['home_team_name'] }}</span>
                        @if($f['home_team_logo'])
                            <img src="{{ $f['home_team_logo'] }}" alt="" class="w-6 h-6 object-contain flex-shrink-0" loading="lazy">
                        @endif
                    </div>

                    {{-- Score / VS --}}
                    <div class="flex-shrink-0 w-12 text-center">
                        <span class="text-sm font-black text-gray-400">vs</span>
                    </div>

                    {{-- Away team --}}
                    <div class="flex-1 flex items-center gap-2 min-w-0">
                        @if($f['away_team_logo'])
                            <img src="{{ $f['away_team_logo'] }}" alt="" class="w-6 h-6 object-contain flex-shrink-0" loading="lazy">
                        @endif
                        <span class="text-sm font-semibold text-white truncate">{{ $f['away_team_name'] }}</span>
                    </div>
                </a>
                @endforeach
            </div>
        @endif
    </section>
    @endif

    {{-- RECENT FIXTURES --}}
    @if($seasonAvailable)
    <section class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl overflow-hidden">
        <h2 class="text-base font-bold text-white px-4 py-3 border-b border-[#2a2a2a] bg-[#0f0f0f]">
            📋 {{ $archive ? 'Arhivski rezultati' : 'Prethodne utakmice' }}
        </h2>
        @if(empty($recentFixtures))
            <p class="text-gray-500 text-sm px-4 py-6">{{ empty($regionalLeague) ? 'Nema odigranih utakmica.' : 'Trenutačno nemamo potvrđene rezultate za prikaz.' }}</p>
        @else
            <div class="divide-y divide-[#2a2a2a]">
                @foreach($recentFixtures as $f)
                <a href="{{ $f['match_url'] }}" class="flex items-center gap-3 px-4 py-3 hover:bg-[#222] transition">
                    {{-- Date --}}
                    <div class="flex-shrink-0 w-20 text-center">
                        <div class="text-xs text-gray-500">{{ \App\Support\MatchTime::local($f['kick_off'])->format('d.m.Y') }}</div>
                        <div class="text-[10px] text-gray-600">FT</div>
                    </div>

                    {{-- Home team --}}
                    <div class="flex-1 flex items-center justify-end gap-2 min-w-0">
                        <span class="text-sm font-semibold text-white truncate text-right">{{ $f['home_team_name'] }}</span>
                        @if($f['home_team_logo'])
                            <img src="{{ $f['home_team_logo'] }}" alt="" class="w-6 h-6 object-contain flex-shrink-0" loading="lazy">
                        @endif
                    </div>

                    {{-- Score --}}
                    <div class="flex-shrink-0 w-16 text-center">
                        <span class="text-sm font-black text-white">
                            {{ $f['score_home'] ?? '?' }} : {{ $f['score_away'] ?? '?' }}
                        </span>
                    </div>

                    {{-- Away team --}}
                    <div class="flex-1 flex items-center gap-2 min-w-0">
                        @if($f['away_team_logo'])
                            <img src="{{ $f['away_team_logo'] }}" alt="" class="w-6 h-6 object-contain flex-shrink-0" loading="lazy">
                        @endif
                        <span class="text-sm font-semibold text-white truncate">{{ $f['away_team_name'] }}</span>
                    </div>
                </a>
                @endforeach
            </div>
        @endif
    </section>
    @endif

    {{-- BACK LINK --}}
    <div class="text-center">
        @if(!empty($regionalLeague) && (empty($upcomingFixtures) || empty($recentFixtures)))
            <a href="{{ $regionalLeague['source'] }}" class="block mb-3 text-sm text-[#CCFF00] hover:underline">{{ $regionalLeague['sourceLabel'] }}</a>
        @endif
        <a href="/liga/{{ $slug }}" class="inline-flex items-center gap-2 text-[#CCFF00] hover:underline text-sm font-semibold">
            ← Natrag na {{ $leagueName }} rezultate
        </a>
    </div>

</div>
