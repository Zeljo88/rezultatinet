<div class="space-y-4">
    <h1 class="text-2xl font-black text-white">Nogometni strijelci <span class="text-[#CCFF00]">{{ $season }}</span></h1>
    @if(!$leagues)
        <p>Za ovu sezonu još nema dostupnih ljestvica strijelaca.</p>
        <a class="inline-block text-[#CCFF00]" href="/nogomet">Nogometne lige i rezultati</a>
    @else
        @if(count($leagues) > 1)
            <nav aria-label="Odabir lige" class="flex flex-wrap gap-2">
                @foreach($leagues as $slug => $league)
                    <a href="{{ $loop->first ? '/strijelci' : '/strijelci?liga='.$slug }}"
                       @if($selected === $slug) aria-current="page" @endif
                       class="rounded-full px-3 py-2 text-sm font-semibold {{ $selected === $slug ? 'bg-[#CCFF00] text-black' : 'bg-[#1a1a1a] text-white hover:underline' }}">{{ $league['name'] }}</a>
                @endforeach
            </nav>
        @endif
        <section class="overflow-hidden rounded-xl border border-[#2a2a2a] bg-[#1a1a1a]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#2a2a2a] px-4 py-3">
                <h2 class="font-bold text-white">{{ $leagues[$selected]['name'] }} · {{ $metric === 'assists' ? 'Asistenti' : 'Strijelci' }}</h2>
                <div class="flex flex-wrap gap-3 text-sm text-[#CCFF00]">
                    <a href="/liga/{{ $selected }}" class="hover:underline">Tablica</a>
                    <a href="/liga/{{ $selected }}/raspored" class="hover:underline">Raspored</a>
                    @if(isset($boards['verified']) || isset($boards['goals']))
                        <a href="/liga/{{ $selected }}/strijelci" class="hover:underline">{{ $selected === 'hnl' ? 'Strijelci HNL-a' : 'Strijelci lige' }}</a>
                    @endif
                </div>
            </div>
            @if(count($boards) > 1)
                <nav aria-label="Statistika igrača" class="flex flex-wrap gap-2 px-4 pt-3">
                    @foreach($boards as $key => $data)
                        <a href="/strijelci?liga={{ $selected }}&amp;prikaz={{ $key }}"
                           @if($metric === $key) aria-current="page" @endif
                           class="rounded-lg px-3 py-2 text-sm font-semibold {{ $metric === $key ? 'bg-[#CCFF00] text-black' : 'bg-[#0f0f0f] text-white hover:underline' }}">{{ $labels[$key] }}</a>
                    @endforeach
                </nav>
            @endif
            <div class="overflow-x-auto">
                @if($metric === 'verified')
                    @include('livewire.partials.verified-hnl-scorers', ['hnlTable' => $boards[$metric]])
                @else
                    @include('livewire.partials.scorer-board', ['board' => $boards[$metric]])
                @endif
            </div>
        </section>
    @endif
</div>
