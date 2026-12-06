@foreach($matches as $match)
    @php
        $kickoff = \App\Support\MatchTime::local($match['kick_off']);
        $round = preg_replace('/^(?:Regular Season|FBiH|RS) - (\d+)$/', '$1. kolo', $match['round'] ?? '');
    @endphp
    <a class="league-match" href="{{ $match['match_url'] }}">
        <div class="league-time">
            <time datetime="{{ $match['status_short'] === 'TBD' ? $kickoff->toDateString() : $kickoff->toIso8601String() }}">{{ $kickoff->format('d.m.Y') }}</time>
            @if($match['is_ft'])
                <span>{{ match ($match['status_short']) { 'AET' => 'Produžeci', 'PEN' => 'Penali', 'AWD' => 'Službeno', default => 'Kraj' } }}</span>
            @elseif(!empty($match['is_live']))
                <strong>{{ $match['status_short'] === 'HT' ? 'Poluvrijeme' : 'U tijeku' }}</strong>
            @elseif(in_array($match['status_short'], ['PST', 'CANC', 'ABD', 'INT', 'SUSP'], true))
                <span>{{ match ($match['status_short']) { 'PST' => 'Odgođeno', 'CANC' => 'Otkazano', default => 'Prekinuto' } }}</span>
            @elseif($match['status_short'] === 'TBD')
                <span>Satnica nije potvrđena</span>
            @else
                <strong>{{ $kickoff->format('H:i') }}</strong>
            @endif
        </div>
        <div class="league-pair">
            @foreach(['home', 'away'] as $side)
                <div>
                    @if($match[$side.'_team_logo'])<img class="club-crest" src="{{ $match[$side.'_team_logo'] }}" alt="" loading="lazy" onerror="this.hidden=true">@endif
                    <span>{{ $match[$side.'_team_name'] }}</span>
                    @if($match['is_ft'] || !empty($match['is_live']))<b>{{ $match['score_'.$side] ?? '–' }}</b>@endif
                </div>
            @endforeach
        </div>
        @if($round && empty($hideRound))<small>{{ $round }}</small>@endif
    </a>
@endforeach
