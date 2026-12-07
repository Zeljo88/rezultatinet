<section data-match-context class="my-4 space-y-3 text-sm text-gray-300">
    <h2 class="text-lg font-bold text-white">{{ $leagueContext['league'] }} · {{ $leagueContext['season'] }}</h2>
    @if($leagueContext['summary'])
        <p data-match-summary>{{ $leagueContext['summary'] }}</p>
    @endif
    @if($previous = $h2h[0] ?? null)
        <p>Prethodni zabilježeni susret ·
            <a data-match-previous href="{{ $previous['match_url'] }}" class="text-[#CCFF00] hover:underline">
                {{ \App\Support\MatchTime::local($previous['kick_off'])->format('d.m.Y.') }}
                {{ $previous['home_team_name'] }} {{ $previous['score_home'] }}–{{ $previous['score_away'] }} {{ $previous['away_team_name'] }}
            </a>
        </p>
    @endif
    @if($leagueContext['sides'])
        <h3 class="font-semibold text-white">Aktualni podaci u natjecanju</h3>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach($leagueContext['sides'] as $side => $club)
                <article data-match-side="{{ $side }}" class="min-w-0 space-y-3 rounded-xl border border-[#2a2a2a] bg-[#1a1a1a] p-4">
                    <h4 class="font-bold text-white">{{ $club['name'] }}</h4>
                    @if($table = $club['standing'])
                        <a data-match-standing href="{{ route('league.page', $hubSlug) }}" class="block text-[#CCFF00] hover:underline">{{ $table['rank'] }}. mjesto · Bodovi {{ $table['points'] }} · Odigrano {{ $table['played'] }}</a>
                    @endif
                    @if($next = $club['next'])
                        <div>
                            <p class="font-semibold">Još u rasporedu</p>
                            <a data-match-next href="{{ $next['url'] }}" class="block py-1 text-[#CCFF00] hover:underline">
                                {{ $next['home'] }} – {{ $next['away'] }}
                                <span class="block text-xs text-gray-300">{{ $next['date'] }} · vrijeme u Zagrebu</span>
                            </a>
                        </div>
                    @endif
                    @if($club['recent'])
                        <div>
                            <p class="font-semibold">Posljednji rezultati</p>
                            <ul>
                                @foreach($club['recent'] as $game)
                                    <li>
                                        <a data-match-form href="{{ $game['url'] }}" class="flex items-center justify-between gap-2 border-b border-[#2a2a2a] py-2 hover:text-[#CCFF00]">
                                            <span>
                                                <span class="block text-xs text-gray-400">{{ $game['date'] }} · {{ $game['outcome'] }}{{ $game['status'] === 'AWD' ? ' · Službeni rezultat' : '' }}</span>
                                                {{ $game['home'] }} – {{ $game['away'] }}
                                            </span>
                                            <strong class="shrink-0">{{ $game['a'] }}–{{ $game['b'] }}</strong>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if($club['scorers'])
                        <div>
                            <a data-match-scorers class="text-[#CCFF00] hover:underline" href="{{ url('/liga/'.$hubSlug.'/strijelci') }}">Strijelci na ljestvici · golovi</a>
                            @foreach($club['scorers'] as $player)
                                <p class="flex justify-between gap-2 pt-1"><span>{{ $player['name'] }}</span><strong>{{ $player['value'] }}</strong></p>
                            @endforeach
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>
