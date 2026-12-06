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
