@if(!empty($summary) && ($summary['leaders'] || $summary['last'] || $summary['next']))
    <section aria-label="Pregled lige" class="mb-4 rounded-xl border border-[#2a2a2a] bg-[#111] p-4 text-sm text-gray-300 space-y-2">
        @if($summary['leaders'])
            @php
                [$first, $second] = $summary['leaders'];
                $gap = $first['points'] - $second['points'];
                $games = $first['played'] - $second['played'];
            @endphp
            <p><strong class="text-white">{{ $first['name'] }}</strong> vodi na tablici i ima {{ \App\Support\LeagueSummary::points($first['points']) }}.
                <strong class="text-white">{{ $second['name'] }}</strong>
                @if($gap === 0) je na drugom mjestu. Klubovi su bodovno izjednačeni.
                @else zaostaje {{ $gap === 1 ? 'jedan bod' : \App\Support\LeagueSummary::points($gap) }} ({{ \App\Support\LeagueSummary::points($second['points']) }}).
                @endif
                @if(abs($games) === 1) {{ $games > 0 ? $second['name'] : $first['name'] }} ima utakmicu manje.
                @elseif($games !== 0) Odigrane utakmice · {{ $first['name'] }} {{ $first['played'] }}, {{ $second['name'] }} {{ $second['played'] }}.
                @endif
            </p>
        @endif
        @foreach(['last' => 'Posljednji rezultat', 'next' => 'Sljedeća utakmica'] as $key => $label)
            @if($game = $summary[$key])
                <p>{{ $label }}{{ $game['round'] ? ' · '.$game['round'].'. kolo' : '' }} ·
                    <time datetime="{{ $game['time']->toIso8601String() }}">{{ $game['time']->format($key === 'next' ? 'd.m. H:i' : 'd.m.') }}</time>@if($key === 'next') ({{ $summary['city'] }})@endif
                    <a class="block text-[#CCFF00] hover:underline" href="{{ $game['url'] }}">{{ $game['home'] }} {{ $game['score'] ?? '–' }} {{ $game['away'] }}</a>
                </p>
            @endif
        @endforeach
        @if(!$summary['next'])
            <p>Još nema potvrđenog termina sljedeće utakmice.</p>
        @endif
    </section>
@endif
