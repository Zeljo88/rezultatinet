<section id="tablica" tabindex="-1" aria-labelledby="naslov-tablice" class="league-standing mb-6 rounded-xl border border-[#2a2a2a] bg-[#111]">
    <div class="px-4 py-3">
        <h2 id="naslov-tablice" class="text-lg font-bold text-white">Tablica {{ $tableDisplay['genitive'] }}</h2>
        @if($seasonStandings->isEmpty())
            <p class="mt-1 text-sm text-gray-400">Tablica {{ $seasonLabel === \App\Support\LeagueSeason::FALLBACK ? 'trenutačno nije dostupna' : 'za sezonu '.$seasonLabel.' još nije dostupna' }}.</p>
        @else
            @php
                $start = (int) $seasonStandings->first()->season;
                $tableSeason = $start.'/'.substr((string) ($start + 1), -2);
                $changes = $seasonStandings->pluck('updated_at')->filter()->sort()->values();
            @endphp
            <p class="mt-1 text-sm text-gray-300">Sezona {{ $tableSeason }}</p>
            @if($showTableArchive ?? false)
                <p class="mt-1 text-sm text-gray-400">{{ $tableDisplay['archiveLabel'] ?? 'Konačni poredak' }}</p>
            @elseif($seasonLabel !== \App\Support\LeagueSeason::FALLBACK && $seasonLabel !== $tableSeason)
                <p class="mt-1 text-sm text-gray-400">Za sezonu {{ $seasonLabel }} još nemamo tablicu. Prikazan je arhivski poredak.</p>
            @elseif($seasonLabel === \App\Support\LeagueSeason::FALLBACK)
                <p class="mt-1 text-sm text-gray-400">Posljednja dostupna tablica. Aktualna sezona još nije potvrđena.</p>
            @endif
        @endif
    </div>
    @if($seasonStandings->isNotEmpty())
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-right text-gray-300 tabular-nums">
                <caption class="sr-only">Poredak klubova {{ $tableDisplay['genitive'] }} za sezonu {{ $tableSeason }}</caption>
                <thead class="border-y border-[#2a2a2a] text-xs text-gray-400">
                    <tr>
                        <th scope="col" class="px-2 py-2">#</th>
                        <th scope="col" class="px-2 text-left">Klub</th>
                        <th scope="col" class="px-2"><abbr title="Odigrane utakmice">U</abbr></th>
                        <th scope="col" class="hidden px-2 sm:table-cell"><abbr title="Pobjede">P</abbr></th>
                        <th scope="col" class="hidden px-2 sm:table-cell"><abbr title="Neriješene">N</abbr></th>
                        <th scope="col" class="hidden px-2 sm:table-cell"><abbr title="Porazi">I</abbr></th>
                        @if($tableDisplay['showGoals'] ?? false)
                            <th scope="col" class="px-2"><abbr title="Postignuti i primljeni golovi">G</abbr></th>
                        @endif
                        <th scope="col" class="px-2"><abbr title="Gol-razlika">GR</abbr></th>
                        <th scope="col" class="px-3">Bodovi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#2a2a2a]">
                    @php $clubSlugs = \App\Support\ClubRoute::slugs($seasonStandings->pluck('team')); @endphp
                    @foreach($seasonStandings as $row)
                        <tr>
                            <td class="px-2 py-2">{{ $row->rank ?? '–' }}</td>
                            <th scope="row" class="px-2 text-left font-semibold text-white">
                                @if($row->team?->logo_url)<img class="club-crest" src="{{ $row->team->logo_url }}" alt="" loading="lazy" onerror="this.hidden=true">@endif
                                @if($clubSlugs->has($row->team_id) && $row->team?->name)
                                    <a href="{{ route('team.page', ['slug' => $clubSlugs[$row->team_id]]) }}" class="hover:text-[#CCFF00]">{{ \App\Support\CompetitionNames::team($row->team, $league, $row->season) }}</a>
                                @else
                                    {{ \App\Support\CompetitionNames::team($row->team, $league, $row->season) ?: 'Nepoznat klub' }}
                                @endif
                            </th>
                            <td class="px-2">{{ $row->played ?? '–' }}</td>
                            <td class="hidden px-2 sm:table-cell">{{ $row->win ?? '–' }}</td>
                            <td class="hidden px-2 sm:table-cell">{{ $row->draw ?? '–' }}</td>
                            <td class="hidden px-2 sm:table-cell">{{ $row->lose ?? '–' }}</td>
                            @if($tableDisplay['showGoals'] ?? false)
                                <td class="px-2">{{ $row->goals_for }}:{{ $row->goals_against }}</td>
                            @endif
                            <td class="px-2">{{ $row->goal_diff > 0 ? '+'.$row->goal_diff : ($row->goal_diff ?? '–') }}</td>
                            <td class="px-3 font-bold text-white">{{ $row->points ?? '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p data-sitemap-ignore class="border-t border-[#2a2a2a] px-4 py-2 text-xs text-gray-400">
            @if($changes->isNotEmpty())
                @php
                    $firstDate = \App\Support\MatchTime::local($changes->first())->format('d.m.Y.');
                    $lastDate = \App\Support\MatchTime::local($changes->last())->format('d.m.Y.');
                @endphp
                Datumi posljednjih izmjena u poretku: {{ $firstDate }}@if($firstDate !== $lastDate) – {{ $lastDate }}@endif
            @endif
            @if($changes->count() !== $seasonStandings->count()) Datum izmjene nije dostupan za sve klubove. @endif
        </p>
    @endif
    <a href="{{ $tableDisplay['tableSource'] ?? $tableDisplay['source'] }}" class="inline-block px-4 pb-3 text-sm font-semibold text-[#CCFF00] hover:underline">{{ $tableDisplay['sourceLabel'] }}</a>
</section>
