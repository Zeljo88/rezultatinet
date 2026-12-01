<section id="kolo" aria-labelledby="naslov-kola" class="mb-4 rounded-xl border border-[#2a2a2a] bg-[#111] overflow-hidden">
    <div class="px-4 py-3 border-b border-[#2a2a2a]">
        <h2 id="naslov-kola" class="text-lg font-bold text-white">{{ $leagueRound['number'] }}. kolo · {{ $season }}</h2>
        <p class="text-xs text-gray-400 mt-1">{{ $leagueRound['localLabel'] }}</p>
    </div>
    <ul class="divide-y divide-[#2a2a2a]">
        @foreach(array_merge($leagueRound['rearranged'], $leagueRound['matches']) as $fixture)
            <li wire:key="league-round-{{ $fixture['id'] }}">
                <a href="{{ $fixture['match_url'] }}" class="block px-4 py-3 text-sm hover:bg-[#222]">
                    <span class="block text-xs text-gray-400 mb-1">
                        @if($fixture['round'] !== $leagueRound['number'])
                            Zaostala utakmica {{ $fixture['round'] }}. kola ·
                        @endif
                        @if($fixture['show_kickoff'])
                            <time datetime="{{ $fixture['kick_off']->toIso8601String() }}">{{ $fixture['kick_off']->format('d.m.Y. H:i') }}</time> ·
                        @endif
                        {{ $fixture['status'] }}
                    </span>
                    <span class="font-semibold text-white">{{ $fixture['home'] }} {{ $fixture['score'] ?? '–' }} {{ $fixture['away'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
