@php
    $rows = $group['fixtures'] ?? $group;
    $statuses = implode(' ', array_unique(array_column($rows, 'filter_key')));
    $open = $group['expanded'] ?? true;
    $leagueSlug = $rows[0]['league_slug'] ?? null;
    $showHnlScorers = $leagueSlug === 'hnl' && ($sections['hnlScorers'] ?? \App\Support\LeagueScorerData::hnlAvailable());
    $parts = explode(' — ', $leagueName, 2);
    $country = count($parts) === 2 ? $parts[0] : '';
    $country = match ($country) {
        'Bosnia', 'Bosnia and Herzegovina' => 'Bosna i Hercegovina', 'Croatia' => 'Hrvatska',
        'Slovenia' => 'Slovenija', 'Serbia' => 'Srbija', 'Montenegro' => 'Crna Gora',
        'Macedonia', 'North Macedonia' => 'Sjeverna Makedonija', 'England' => 'Engleska',
        'Spain' => 'Španjolska', 'Germany' => 'Njemačka', 'Italy' => 'Italija', 'France' => 'Francuska',
        default => $country,
    };
    $name = match ($leagueSlug) {
        'premijer-liga-bih' => 'WWIN liga BiH', 'hnl' => 'SuperSport HNL',
        default => $parts[1] ?? $parts[0],
    };
@endphp
<section class="score-league" wire:key="league-{{ $selectedDate }}-{{ md5($leagueName) }}"
         data-statuses="{{ $statuses }}" data-section-version="{{ $version }}">
    <header class="score-league-head">
        <button class="score-league-toggle" type="button" data-open="{{ (int) $open }}" aria-expanded="{{ $open ? 'true' : 'false' }}">
            @if(!empty($rows[0]['league_logo']))<img src="{{ $rows[0]['league_logo'] }}" alt="" loading="lazy">@endif
            <span class="score-league-name">@if($country)<small>{{ $country }}</small>@endif<strong>{{ $name ?: 'Ostale lige' }}</strong></span>
            <span class="score-chevron" aria-hidden="true"></span>
        </button>
        @if($leagueSlug && in_array($leagueSlug, \App\Support\SitemapLeaguePolicy::SLUGS, true))
            <nav class="score-league-links{{ $showHnlScorers ? ' has-scorers' : '' }}" aria-label="{{ $name }}">
                <a class="score-table" href="/liga/{{ $leagueSlug }}">Tablica</a>
                <a class="score-table" href="/liga/{{ $leagueSlug }}/raspored">Raspored</a>
                @if($showHnlScorers)
                    <a class="score-table" href="/liga/hnl/strijelci">Strijelci HNL-a</a>
                @endif
            </nav>
        @endif
    </header>
    <div class="score-rows">
        @foreach($rows as $fixture)
            @php
                $type = $fixture['type'] ?? 'football';
                $status = $fixture['status_short'] ?? '';
                $category = $fixture['filter_key'] ?? 'zakazano';
                $live = $category === 'uzivo';
                $finished = $category === 'zavrseno';
                $kickoff = !empty($fixture['date_only']) ? '–' : \App\Support\MatchTime::local($fixture['kick_off'])->format('H:i');
                $clock = match (true) {
                    $status === 'HT' => 'Pol.',
                    $live && $type === 'football' && isset($fixture['elapsed_minute']) => $fixture['elapsed_minute']."′",
                    $live => $type === 'basketball' ? ($fixture['status_label'] ?? 'Uživo') : 'Uživo',
                    $status === 'AWD' => 'Službeno',
                    $finished => 'Kraj',
                    default => $kickoff,
                };
                $notice = match ($status) {
                    'PST' => 'Odgođeno', 'CANC' => 'Otkazano', 'ABD', 'INT', 'SUSP' => 'Prekinuto',
                    'TBD' => 'Termin nije potvrđen', 'NS' => $category === 'ostalo' ? 'Nepotvrđeno' : '',
                    default => '',
                };
                $id = (int) $fixture['id'];
            @endphp
{{-- Keep repeated markup compact. Team names and labels retain their original spacing. --}}
<div class="score-match" wire:key="match-row-{{ $type === 'football' ? '' : $type.'-' }}{{ $id }}" data-status="{{ $category }}">
<button type="button" class="score-star" data-match="{{ $id }}" aria-pressed="false" aria-label="Favorit: {{ $fixture['home_team_name'] }} — {{ $fixture['away_team_name'] }}"></button>
<div class="score-clock">@if($live)<i class="score-live-dot" aria-hidden="true"></i>@endif<span>{{ $clock }}</span>@if($notice)<small>{{ $notice }}</small>@endif</div>
<div class="score-teams">
@foreach(['home', 'away'] as $side)
<div class="score-team"><span class="score-crest" aria-hidden="true"><small>{{ mb_strtoupper(mb_substr($fixture[$side.'_team_name'], 0, 1)) }}</small>
@if($logo = $fixture[$side.'_team_logo'] ?? null)
<img src="{{ $logo }}" alt="" loading="lazy" onload="this.previousElementSibling.hidden = true" onerror="this.hidden = true">
@endif
</span>
@if($type === 'football' && !empty($fixture[$side.'_team_slug']))
<a href="/tim/{{ $fixture[$side.'_team_slug'] }}">{{ $fixture[$side.'_team_name'] }}</a>
@else
<span>{{ $fixture[$side.'_team_name'] }}</span>
@endif
</div>
@endforeach
</div>
@if($type === 'football')
<a class="match-row-link score-values" aria-label="{{ $fixture['home_team_name'] }} — {{ $fixture['away_team_name'] }}" href="{{ $fixture['match_url'] ?? '/utakmica/'.$id }}">
@else
<div class="score-values">
@endif
@if($type === 'tennis' && !empty($fixture['score_sets']))
<b>{{ $fixture['score_sets'] }}</b>
@else
<b>{{ $live || $finished ? ($fixture['score_home'] ?? '–') : '–' }}</b><b>{{ $live || $finished ? ($fixture['score_away'] ?? '–') : '–' }}</b>
@endif
@if($type === 'football')</a>@else</div>@endif
</div>
        @endforeach
    </div>
</section>
