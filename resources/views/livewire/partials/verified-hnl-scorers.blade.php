<p class="px-4 py-3 text-sm text-gray-300">
    Poredak nakon {{ $hnlTable['finished'] }} utakmice, zaključno s {{ $hnlTable['through'] }}
    Provjereno {{ \Illuminate\Support\Carbon::parse($hnlTable['verified_on'])->format('d.m.Y.') }}
    <a class="text-[#CCFF00] hover:underline" href="https://hnl.hr/statistika/strijelci/">Službena lista strijelaca SuperSport HNL-a</a>
</p>
<table class="w-full text-sm text-left">
    <thead class="text-gray-400">
        <tr><th class="px-3 py-2">#</th><th>Igrač</th><th>Klub</th><th class="px-3 text-right">Golovi</th></tr>
    </thead>
    <tbody>
        @php($rank = 1)
        @foreach($hnlTable['groups'] as $goals => $players)
            @foreach($players as $name => $club)
                <tr class="border-t border-[#2a2a2a]">
                    <td class="px-3 py-2 text-gray-400">{{ $rank }}</td><th scope="row">{{ $name }}</th>
                    <td>{{ $club }}</td><td class="px-3 text-right font-bold text-[#CCFF00]">{{ $goals }}</td>
                </tr>
            @endforeach
            @php($rank += count($players))
        @endforeach
    </tbody>
</table>
