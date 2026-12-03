<div class="league-centre space-y-4">
    @include('livewire.partials.league-header', ['pageName' => 'Strijelci', 'heading' => $leagueName, 'displaySeason' => $season])

    {{-- SCORERS LIST --}}
    <section class="bg-[#1a1a1a] border border-[#2a2a2a] rounded-xl overflow-hidden">
        <h2 class="text-base font-bold text-white px-4 py-3 border-b border-[#2a2a2a] bg-[#0f0f0f]">
            Lista strijelaca — {{ $leagueName }} {{ $season }}
        </h2>
        @if($hasAssists)
            <a href="/strijelci?liga={{ $slug }}&amp;prikaz=assists"
               class="inline-block px-4 py-3 text-sm font-semibold text-[#CCFF00] hover:underline">Asistenti</a>
        @endif
        @if($board)
            @include('livewire.partials.scorer-board', ['metric' => 'goals'])
        @else
            <div class="px-4 py-8 text-center text-gray-500">
                @if($slug === 'hnl')
                    <p>Još nemamo potvrđene podatke o strijelcima za ovu sezonu.</p>
                    <a class="mt-2 inline-block text-[#CCFF00] hover:underline" href="https://hnl.hr/statistika/strijelci/">Službena lista strijelaca SuperSport HNL-a</a>
                @elseif(!empty($regionalLeague))
                    <p>Nema dostupnih podataka o strijelcima za ovu sezonu.</p>
                    <a class="mt-2 inline-block text-[#CCFF00] hover:underline" href="{{ $regionalLeague['source'] }}">{{ $regionalLeague['sourceLabel'] }}</a>
                @else
                    <p>Nema dostupnih podataka o strijelcima.</p>
                @endif
            </div>
        @endif
    </section>

    {{-- BACK LINK --}}
    <div class="text-center">
        <a href="/liga/{{ $slug }}" class="inline-flex items-center gap-2 text-[#CCFF00] hover:underline text-sm font-semibold">
            ← Natrag na {{ $leagueName }} rezultate
        </a>
    </div>

</div>
