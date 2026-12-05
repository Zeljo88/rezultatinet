<section id="tablica" tabindex="-1" class="league-standing rounded-xl border border-[#2a2a2a] bg-[#111]">
    @if($tableBehind)
        <p class="px-4 pt-4 text-sm text-gray-300">Tablica još ne uključuje sve zabilježene rezultate.</p>
    @endif
    @if($tableProvisional)
        <p class="px-4 pt-4 text-sm text-gray-300"><strong>Privremeni poredak</strong> prema dostupnim rezultatima. Kod jednakog broja bodova redom gledamo gol-razliku, broj postignutih golova i prethodni potvrđeni poredak. Službeni redoslijed može se razlikovati.</p>
    @endif
    @if(empty($storedArchive) && $slug === 'prva-liga-fbih')
        <p class="px-4 pt-4 text-sm text-gray-300">Za službenu tablicu i odluke o bodovima pogledajte <a class="underline" href="https://www.nsfbih.ba/takmicenja/wwin-prva-liga-fbih">NS FBiH</a>.</p>
    @elseif(empty($storedArchive) && $slug === 'prva-liga-rs')
        <p class="px-4 pt-4 text-sm text-gray-300">Pogledajte <a class="underline" href="https://fsrs.org/prva-liga?prikaz=tabela">službenu tablicu Prve lige RS</a>.</p>
    @endif
    @if(empty($standings))
        <p class="p-4 text-sm text-gray-300">
            Tablica trenutačno nije dostupna.
            @if(\App\Support\LeagueRoute::hasSchedule($slug))
                <a class="underline" href="/liga/{{ $slug }}/raspored?prikaz=rezultati">Pogledaj dostupne rezultate</a>
            @endif
        </p>
    @else
        @php($storedSeason = $slug === 'major-league-soccer' ? (string) $standings[0]['season'] : \App\Support\LeagueSeason::format($standings[0]['season']))
        <h2 class="px-4 py-3 font-bold">Tablica {{ $storedSeason }} @if(!empty($storedArchive)) · Arhiva @elseif($tableBehind || $storedSeason !== $seasonLabel) · Posljednji dostupni poredak @endif</h2>
        <div class="overflow-x-auto">
            <table>
                <thead><tr>
                    <th scope="col">#</th><th scope="col" class="text-left">Klub</th>
                    <th scope="col">U</th><th scope="col" class="league-detail">P</th>
                    <th scope="col" class="league-detail">N</th><th scope="col" class="league-detail">I</th>
                    @if($bosniaTable)<th scope="col" class="league-detail">Golovi</th>@endif
                    <th scope="col">GR</th><th scope="col">Bodovi</th>
                </tr></thead>
                <tbody>
                    @foreach($standings as $row)
                        <tr>
                            <td>{{ $row['rank'] }}</td>
                            <th scope="row" class="text-left">
                                @if($row['team_logo'])<img class="club-crest" src="{{ $row['team_logo'] }}" alt="" loading="lazy" onerror="this.hidden=true">@endif
                                @if($row['team_slug'])<a href="/tim/{{ $row['team_slug'] }}">{{ $row['team_name'] }}</a>@else{{ $row['team_name'] }}@endif
                                @if($row['description'] && !($tableProvisional && $row['description'] === \App\Services\BosniaStandingsCalculator::PROVISIONAL))<small class="hidden sm:block text-gray-400">{{ $row['description'] }}</small>@endif
                            </th>
                            <td>{{ $row['played'] ?? '–' }}</td>
                            <td class="league-detail">{{ $row['win'] ?? '–' }}</td>
                            <td class="league-detail">{{ $row['draw'] ?? '–' }}</td>
                            <td class="league-detail">{{ $row['lose'] ?? '–' }}</td>
                            @if($bosniaTable)
                                <td class="league-detail">{{ isset($row['goals_for'], $row['goals_against']) ? $row['goals_for'].':'.$row['goals_against'] : '–' }}</td>
                            @endif
                            <td>{{ $row['goal_diff'] > 0 ? '+' : '' }}{{ $row['goal_diff'] ?? '–' }}</td>
                            <td>{{ $row['points'] ?? '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($bosniaTable && $slug === 'prva-liga-fbih')
            @foreach($standings as $row)
                @continue(!isset($row['win'], $row['draw'], $row['points']))
                @php($regularPoints = 3 * $row['win'] + $row['draw'])
                @if((int) $row['points'] !== $regularPoints)
                    <p class="p-4 text-sm text-gray-300">{{ $row['team_name'] }} u prikazanoj tablici ima {{ \App\Support\LeagueSummary::points($row['points']) }}. Samo prema pobjedama i remijima zbroj bi bio {{ \App\Support\LeagueSummary::points($regularPoints) }}.</p>
                @endif
            @endforeach
        @endif
    @endif
</section>
