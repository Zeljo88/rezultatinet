<table class="w-full text-sm text-left">
    <thead class="text-gray-400"><tr>
        <th class="px-3 py-2">#</th><th>Igrač</th><th>Klub</th>
        <th class="px-3 text-right">{{ $metric === 'assists' ? 'Asistencije' : 'Golovi' }}</th>
    </tr></thead>
    <tbody>
        @foreach($board['rows'] as $row)
            <tr class="border-t border-[#2a2a2a]">
                <td class="px-3 py-2 text-gray-400">{{ $row['rank'] }}</td>
                <th scope="row">{{ $row['name'] }}</th><td>{{ $row['club'] }}</td>
                <td class="px-3 text-right font-bold text-[#CCFF00]">{{ $row['value'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
