@php($partial = \App\Support\ScorerBoards::isPartial($board))
@if(!empty($board['interim']))
    <p class="px-4 py-3 text-sm text-gray-300">Privremeni pregled. Igračima s posljednje ljestvice pribrajamo potvrđene golove iz završenih utakmica. Novi strijelci i nepovezani golovi čekaju sljedeću ljestvicu.
        @if(!empty($board['pendingGoals']))Za neke utakmice još nemamo potpune podatke o golovima.@endif
    </p>
@elseif($partial)
    <p class="px-4 py-3 text-sm text-gray-300">Podaci su djelomični. Prikazani su samo igrači za koje imamo podatke o {{ $metric === 'assists' ? 'asistencijama' : 'golovima' }}.</p>
@endif
<table class="w-full text-sm text-left">
    <thead class="text-gray-400"><tr>
        @unless($partial)<th class="px-3 py-2">#</th>@endunless
        <th class="{{ $partial ? 'px-3 py-2' : '' }}">Igrač</th><th>Klub</th>
        <th class="px-3 text-right">{{ $metric === 'assists' ? 'Asistencije' : 'Golovi' }}</th>
    </tr></thead>
    <tbody>
        @foreach($board['rows'] as $row)
            <tr class="border-t border-[#2a2a2a]">
                @unless($partial)<td class="px-3 py-2 text-gray-400">{{ $row['rank'] }}</td>@endunless
                <th scope="row" class="{{ $partial ? 'px-3 py-2' : '' }}">{{ $row['name'] }}</th><td>{{ $row['club'] }}</td>
                <td class="px-3 text-right font-bold text-[#CCFF00]">{{ $row['value'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
