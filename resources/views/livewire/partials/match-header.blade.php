{{-- Match header --}}
<div class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl p-3 sm:p-6 mb-4">
    <div class="text-center text-xs text-gray-500 mb-4">
        @if(!empty($hubSlug))
            <a href="{{ route('league.page', $hubSlug) }}" class="text-[#CCFF00] hover:underline">{{ $fixture->league->name }}</a>
        @else
            {{ $fixture->league?->name }}
        @endif
        @if(!empty($leagueContext['round']))
            · <a data-match-round href="{{ $leagueContext['round']['url'] }}" class="text-[#CCFF00] hover:underline">{{ $isFT ? 'Rezultati' : 'Raspored' }} · {{ $leagueContext['round']['label'] }}</a>
        @elseif(filled($fixture->round))
            &bull; {{ $fixture->round }}
        @endif
        @if(!empty($scheduleSlug))
            · <a href="{{ route('league.schedule', $scheduleSlug) }}" class="text-[#CCFF00] hover:underline">Raspored lige</a>
        @endif
    </div>
    @php
        $clubs = \App\Support\ClubRoute::slugs([$fixture->homeTeam, $fixture->awayTeam]);
        $home = $clubs->get($fixture->home_team_id);
        $away = $clubs->get($fixture->away_team_id);
        $homeTeamUrl = $home ? route('team.page', ['slug' => $home]) : null;
        $awayTeamUrl = $away ? route('team.page', ['slug' => $away]) : null;
    @endphp
    <h1 class="flex items-center justify-between gap-2 sm:gap-4">
        <span class="min-w-0 flex-1 text-center [overflow-wrap:anywhere]">
            @if($fixture->homeTeam->logo_url)
                <img src="{{ $fixture->homeTeam->logo_url }}" class="w-16 h-16 mx-auto mb-2 object-contain" alt="{{ $fixture->homeTeam->name }}" loading="lazy">
            @endif
            @if($homeTeamUrl)
                <a href="{{ $homeTeamUrl }}" class="font-bold text-white text-lg hover:text-[#CCFF00] transition">{{ $fixture->homeTeam->name }}</a>
            @else
                <span class="font-bold text-white text-lg">{{ $fixture->homeTeam->name }}</span>
            @endif
        </span>
        <span class="text-center min-w-[88px] sm:min-w-[120px]">
            @if($hasScore)
                <span class="block text-5xl font-black {{ $isLive ? 'text-[#CCFF00]' : 'text-white' }}">
                    <span id="score-home">{{ $scoreHome }}</span><span class="text-gray-500 text-3xl mx-1">-</span><span id="score-away">{{ $scoreAway }}</span>
                </span>
                @if($score && $score->home_halftime !== null && !in_array($fixture->status_short, ['1H', 'NS', 'AWD']))
                    <span class="block text-xs text-gray-500 mt-1">Poluvrijeme: {{ $score->home_halftime }} - {{ $score->away_halftime }}</span>
                @endif
            @elseif(empty($matchNotice))
                <span class="block text-3xl font-black text-gray-500">{{ \App\Support\MatchTime::local($fixture->kick_off)->format('H:i') }}</span>
            @endif
            <span class="block mt-2">
                @if($isLive)
                    <span class="inline-flex items-center gap-1 bg-[#FF3B30] text-white text-xs font-bold px-2 py-1 rounded">
                        <span class="w-1.5 h-1.5 bg-white rounded-full animate-pulse"></span>{{ $fixture->elapsed_minute }}{{ $fixture->elapsed_extra ? '+' . $fixture->elapsed_extra : '' }}'
                    </span>
                @elseif($isHT)
                    <span class="text-yellow-400 text-sm font-bold">Poluvrijeme</span>
                @elseif($isFT)
                    <span class="text-gray-400 text-sm">{{ $fixture->status_short === 'AWD' ? 'Službeni rezultat' : 'Kraj utakmice' }}</span>
                @elseif(empty($matchNotice))
                    <span class="text-gray-500 text-xs">{{ \App\Support\MatchTime::local($fixture->kick_off)->format('d.m.Y') }}</span>
                @endif
            </span>
        </span>
        <span class="min-w-0 flex-1 text-center [overflow-wrap:anywhere]">
            @if($fixture->awayTeam->logo_url)
                <img src="{{ $fixture->awayTeam->logo_url }}" class="w-16 h-16 mx-auto mb-2 object-contain" alt="{{ $fixture->awayTeam->name }}" loading="lazy">
            @endif
            @if($awayTeamUrl)
                <a href="{{ $awayTeamUrl }}" class="font-bold text-white text-lg hover:text-[#CCFF00] transition">{{ $fixture->awayTeam->name }}</a>
            @else
                <span class="font-bold text-white text-lg">{{ $fixture->awayTeam->name }}</span>
            @endif
        </span>
    </h1>
    @if(!empty($matchNotice))
        <p class="mt-4 text-center text-sm font-semibold text-gray-200">{{ $matchNotice }}</p>
        @if(!empty($overdue))
            @php
                $kickoff = \App\Support\MatchTime::local($fixture->kick_off);
            @endphp
            @if(\App\Support\ReviewedFixtures::dateOnly($fixture))
                <p class="mt-1 text-center text-xs text-gray-400">Zabilježeni datum <time datetime="{{ $kickoff->toDateString() }}">{{ $kickoff->format('d.m.Y.') }}</time></p>
            @else
                <p class="mt-1 text-center text-xs text-gray-400">Zabilježeni termin <time datetime="{{ $kickoff->toIso8601String() }}">{{ $kickoff->format('d.m.Y. H:i') }}</time> po zagrebačkom vremenu</p>
            @endif
        @endif
    @endif
</div>
