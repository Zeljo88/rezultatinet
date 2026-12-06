@php
    $today = \App\Support\MatchTime::today();
    $day = \Carbon\CarbonImmutable::parse($selectedDate, \App\Support\MatchTime::ZONE)->locale('hr');
    $first = $today->subDays(3);
    $last = $today->addDays(7);
    $stripStart = $day->subDay()->max($first)->min($last->subDays(4));
    $dayName = fn ($d) => match ($d->toDateString()) {
        $today->toDateString() => 'Danas',
        $today->addDay()->toDateString() => 'Sutra',
        $today->subDay()->toDateString() => 'Jučer',
        default => $d->locale('hr')->isoFormat('ddd'),
    };
    $filters = ['sve' => ['Sve', 'all'], 'uzivo' => ['Uživo', 'live'], 'zavrseno' => ['Gotovo', 'finished'], 'zakazano' => ['Raspored', 'upcoming']];
    $dayIds = [];
    foreach ($fixtures as $group) {
        foreach ($group['fixtures'] ?? $group as $row) {
            $dayIds[] = (int) $row['id'];
        }
    }
@endphp
<div data-live-scores class="scoreboard"
    x-data="{
        activeFilter: 'sve', favorites: [], pageTitle: document.title,
        pendingDay: '', dayError: '',
        init() {
            try {
                const saved = JSON.parse(localStorage.getItem('rezultati:favoriti:{{ $sport }}') || '[]');
                if (Array.isArray(saved)) this.favorites = saved.filter(Number.isInteger);
            } catch {}
        },
        async switchDay(date, control) {
            if (this.pendingDay) return;
            this.dayError = '';
            if (date === this.$wire.selectedDate) return;
            const hadFocus = document.activeElement === control;
            this.pendingDay = date;
            try {
                await this.$wire.$call('setDate', date);
                if (this.$wire.selectedDate !== date) this.dayError = 'Taj datum više nije dostupan. Odaberite drugi dan.';
            } catch {
                this.dayError = 'Utakmice se nisu učitale. Pokušajte ponovno.';
            } finally {
                this.pendingDay = '';
                this.$nextTick(() => {
                    this.$refs.calendar.value = this.$wire.selectedDate;
                    if (!hadFocus || document.activeElement !== document.body) return;
                    const target = control.isConnected &amp;&amp; !control.disabled
                        ? control : this.$refs.days.querySelector('.score-day[aria-pressed=true]');
                    target?.focus({ preventScroll: true });
                });
            }
        },
        toggleFavorite(id) {
            this.favorites = this.favorites.includes(id) ? this.favorites.filter(item => item !== id) : [...this.favorites, id];
            try { localStorage.setItem('rezultati:favoriti:{{ $sport }}', JSON.stringify(this.favorites)); } catch {}
        }
    }"
    @unless($keepPageTitle ?? false)
    x-effect="document.title = $wire.selectedDate === '{{ $today->toDateString() }}'
        ? ($wire.counts.live ? 'UŽIVO (' + $wire.counts.live + ') | rezultati.net' : pageTitle)
        : $wire.selectedDate.split('-').reverse().join('.') + '. | rezultati.net'"
    @endunless
    x-init="
        let focusedMatch = null;
        $wire.$hook('morph', ({ el }) => {
            const active = document.activeElement;
            focusedMatch = el.contains(active) &amp;&amp; active.matches('.match-row-link')
                ? { node: active, href: active.getAttribute('href') } : null;
        });
        $wire.$hook('morphed', () => {
            const match = focusedMatch; focusedMatch = null;
            $nextTick(() => {
                if (match?.node.isConnected &amp;&amp; match.node.getAttribute('href') === match.href
                    &amp;&amp; match.node.getClientRects().length &amp;&amp; document.activeElement === document.body)
                    match.node.focus({ preventScroll: true });
            });
        });
    ">
    @if($sport === 'football')
        <live-score-feed hidden wire:key="score-feed-{{ $selectedDate }}" data-channel="live-scores"
            data-action="loadFixtures" data-day="{{ $selectedDate }}" data-from="{{ $day->startOfDay()->timestamp }}"
            data-until="{{ $day->startOfDay()->addDay()->addHours(4)->timestamp }}"></live-score-feed>
    @endif
    <div class="score-controls">
        <div class="score-filterbar" aria-label="Prikaz utakmica" role="group">
            @foreach($filters as $key => [$label, $countKey])
                <button type="button" class="score-filter" @click="activeFilter = '{{ $key }}'"
                    :aria-pressed="activeFilter === '{{ $key }}'" data-filter="{{ $key }}">
                    @if($key === 'uzivo')<i class="score-live-dot" aria-hidden="true"></i>@endif
                    {{ $label }} <small>{{ $counts[$countKey] ?? 0 }}</small>
                </button>
            @endforeach
            <button type="button" class="score-filter score-favorites" data-filter="favoriti"
                    @click="activeFilter = 'favoriti'" :aria-pressed="activeFilter === 'favoriti'">
                <span aria-hidden="true">☆</span> Favoriti
            </button>
        </div>
        <div class="score-days" role="group" aria-label="Odabir dana" x-ref="days" :aria-busy="!!pendingDay">
            <button type="button" class="score-step" aria-label="Prethodni dan"
                    data-step="{{ $prevDate }}" :aria-disabled="!!pendingDay || $el.disabled"
                    @click="switchDay($el.dataset.step, $el)" @disabled($day->lte($first))>‹</button>
            @for($i = 0; $i < 5; $i++)
                @php $d = $stripStart->addDays($i); @endphp
                <button type="button" class="score-day" wire:key="day-{{ $d->toDateString() }}"
                        @click="switchDay($el.dataset.day, $el)" data-day="{{ $d->toDateString() }}" :aria-disabled="!!pendingDay"
                        aria-pressed="{{ $d->toDateString() === $selectedDate ? 'true' : 'false' }}">
                    <strong>{{ $dayName($d) }}</strong><small>{{ $d->format('d.m.') }}</small>
                </button>
            @endfor
            <button type="button" class="score-step" aria-label="Sljedeći dan"
                    data-step="{{ $nextDate }}" :aria-disabled="!!pendingDay || $el.disabled"
                    @click="switchDay($el.dataset.step, $el)" @disabled($day->gte($last))>›</button>
            <label class="score-calendar" title="Kalendar">
                <span class="score-calendar-icon" aria-hidden="true"></span><span class="score-calendar-text">Kalendar</span>
                <select aria-label="Kalendar utakmica" x-ref="calendar" :disabled="!!pendingDay"
                        @change="switchDay($el.value, $el)">
                    @for($i = 0; $i <= $first->diffInDays($last); $i++)
                        @php $d = $first->addDays($i); @endphp
                        <option value="{{ $d->toDateString() }}" @selected($d->toDateString() === $selectedDate)>{{ $dayName($d) }} · {{ $d->format('d.m.Y.') }}</option>
                    @endfor
                </select>
            </label>
        </div>
        <div role="status" aria-live="polite" aria-atomic="true">
            <span class="sr-only" x-show="!pendingDay">{{ $day->locale('bs')->translatedFormat('j. F Y.') }}</span>
            <p wire:ignore class="score-day-message" x-cloak x-show="pendingDay"
               x-text="pendingDay ? 'Učitavanje utakmica za ' + pendingDay.split('-').reverse().join('.') + '. …' : ''"></p>
            <p wire:ignore class="score-day-message score-day-error" x-cloak x-show="dayError" x-text="dayError"></p>
        </div>
    </div>

    @if(empty($fixtures))
        <p class="score-empty">Nema utakmica za odabrani datum.</p>
    @else
        @foreach($filters as $key => [$label, $countKey])
            @if($key !== 'sve' && empty($counts[$countKey]))
                <p class="score-empty" x-cloak x-show="activeFilter === '{{ $key }}'">{{ match($key) {
                    'uzivo' => 'Nema utakmica uživo za odabrani dan.',
                    'zavrseno' => 'Nema završenih utakmica za odabrani dan.',
                    default => 'Nema zakazanih utakmica za odabrani dan.',
                } }}</p>
            @endif
        @endforeach
        <p class="score-empty" x-cloak x-show="activeFilter === 'favoriti' && !{{ json_encode($dayIds) }}.some(id => favorites.includes(id))">
            Nema omiljenih utakmica za ovaj dan. Označite utakmicu zvjezdicom.
        </p>

        @foreach($fixtures as $leagueName => $group)
            @php
                $rows = $group['fixtures'] ?? $group;
                $statuses = collect($rows)->pluck('filter_key')->filter()->unique()->values();
                $ids = array_map('intval', array_column($rows, 'id'));
                $leagueSlug = $rows[0]['league_slug'] ?? null;
                $showHnlScorers = $leagueSlug === 'hnl' && \App\Support\LeagueScorerData::hnlAvailable();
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
                     x-data="{ open: {{ ($group['expanded'] ?? true) ? 'true' : 'false' }} }"
                     x-show="activeFilter === 'sve' || (activeFilter === 'favoriti' ? {{ json_encode($ids) }}.some(id => favorites.includes(id)) : {{ $statuses->toJson() }}.includes(activeFilter))">
                <header class="score-league-head">
                    <button class="score-league-toggle" type="button" @click="open = !open" :aria-expanded="open || activeFilter !== 'sve'" :disabled="activeFilter !== 'sve'">
                        @if(!empty($rows[0]['league_logo']))<img src="{{ $rows[0]['league_logo'] }}" alt="" loading="lazy">@endif
                        <span class="score-league-name">@if($country)<small>{{ $country }}</small>@endif<strong>{{ $name ?: 'Ostale lige' }}</strong></span>
                        <span class="score-chevron" x-show="activeFilter === 'sve'" x-text="open ? '▾' : '▸'" aria-hidden="true"></span>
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
                <div x-show="open || activeFilter !== 'sve'">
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
                        <div class="score-match" wire:key="match-row-{{ $type === 'football' ? '' : $type.'-' }}{{ $id }}"
                             data-status="{{ $category }}" x-show="activeFilter === 'sve' || activeFilter === '{{ $category }}' || (activeFilter === 'favoriti' && favorites.includes({{ $id }}))">
                            <button type="button" class="score-star" :aria-pressed="favorites.includes({{ $id }})" @click="toggleFavorite({{ $id }})"
                                    aria-label="Favorit: {{ $fixture['home_team_name'] }} — {{ $fixture['away_team_name'] }}">
                                <span aria-hidden="true" x-text="favorites.includes({{ $id }}) ? '★' : '☆'">☆</span>
                            </button>
                            <div class="score-clock">@if($live)<i class="score-live-dot" aria-hidden="true"></i>@endif<span>{{ $clock }}</span>@if($notice)<small>{{ $notice }}</small>@endif</div>
                            <div class="score-teams">
                                @foreach(['home', 'away'] as $side)
                                    <div class="score-team">
                                        <span class="score-crest" aria-hidden="true">
                                            <small>{{ mb_strtoupper(mb_substr($fixture[$side.'_team_name'], 0, 1)) }}</small>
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
                                    @foreach(['home', 'away'] as $side)
                                        <b>{{ $live || $finished ? ($fixture['score_'.$side] ?? '–') : '–' }}</b>
                                    @endforeach
                                @endif
                            @if($type === 'football')</a>@else</div>@endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    @endif
</div>
