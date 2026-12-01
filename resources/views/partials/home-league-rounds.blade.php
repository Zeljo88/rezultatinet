<section aria-labelledby="sljedece-kolo" class="mb-6">
    <h2 id="sljedece-kolo" class="mb-3 text-xl font-bold text-white">Sljedeće kolo</h2>
    <div class="grid gap-3 lg:grid-cols-2">
        @foreach($sections as $section)
            @php($round = $section['round'])
            <section class="min-w-0 rounded-xl border border-[#2a2a2a] bg-[#111] p-4">
                <h3 class="font-bold text-white">{{ $section['name'] }}{{ !empty($round['matches']) ? ' · '.$round['number'].'. kolo' : '' }}</h3>
                @if(empty($round['matches']) && empty($round['rearranged']))
                    <p class="my-3 text-sm text-gray-400">Još nema potvrđenih utakmica za sljedeće kolo.</p>
                @else
                    <p class="mt-1 text-xs text-gray-400">Lokalno vrijeme · {{ $section['city'] }}</p>
                    <ul class="my-2 divide-y divide-[#2a2a2a]">
                        @foreach(array_merge($round['rearranged'], $round['matches']) as $match)
                            <li>
                                <a href="{{ $match['match_url'] }}" class="block py-2 text-sm hover:text-[#CCFF00]">
                                    <span class="block text-xs text-gray-400">
                                        @if($match['round'] !== $round['number'])
                                            Zaostala utakmica {{ $match['round'] }}. kola ·
                                        @endif
                                        @if($match['show_kickoff'])
                                            <time datetime="{{ $match['kick_off']->toAtomString() }}">{{ $match['kick_off']->format('d.m. H:i') }}</time> ·
                                        @endif
                                        {{ $match['status'] }}
                                    </span>
                                    {{ $match['home'] }} – {{ $match['away'] }} @if($match['score'])<strong>{{ $match['score'] }}</strong>@endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <nav aria-label="{{ $section['name'] }}" class="flex flex-wrap gap-x-5 gap-y-2 text-sm font-semibold text-[#CCFF00]">
                    <a class="py-1 hover:underline" href="{{ route('league.page', $section['slug']) }}">Tablica</a>
                    <a class="py-1 hover:underline" href="{{ route('league.schedule', $section['slug']) }}">Cijeli raspored</a>
                </nav>
            </section>
        @endforeach
    </div>
</section>
