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
@endphp
<div data-live-scores class="scoreboard"
    data-board-day="{{ $selectedDate }}" data-board-token="{{ $sections['token'] ?? '' }}"
    @click="handleBoardClick($event)"
    x-data="{
        activeFilter: 'sve', favorites: [], expanded: {}, pageTitle: document.title,
        pendingDay: '', dayError: '',
        init() {
            try {
                const saved = JSON.parse(localStorage.getItem('rezultati:favoriti:{{ $sport }}') || '[]');
                if (Array.isArray(saved)) this.favorites = saved.filter(Number.isInteger);
            } catch {}
            this.$watch('activeFilter', () => this.syncBoard());
        },
        async switchDay(date, control) {
            if (this.pendingDay) return;
            this.dayError = '';
            if (date === this.$wire.selectedDate) return;
            const hadFocus = document.activeElement === control;
            this.pendingDay = date;
            try {
                await this.$wire.$call('setDate', date, window.scoreDays?.token(this.$root, date) ?? null, !!window.scoreDays?.expand);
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
        handleBoardClick(event) {
            const button = event.target.closest('.score-star, .score-league-toggle');
            if (!button || button.disabled) return;
            if (button.matches('.score-star')) {
                const id = Number(button.dataset.match);
                this.favorites = this.favorites.includes(id) ? this.favorites.filter(item => item !== id) : [...this.favorites, id];
                try { localStorage.setItem('rezultati:favoriti:{{ $sport }}', JSON.stringify(this.favorites)); } catch {}
                button.setAttribute('aria-pressed', String(this.favorites.includes(id)));
                if (this.activeFilter === 'favoriti') this.$root.querySelector('[data-filter=favoriti]')?.focus({ preventScroll: true });
                return;
            }
            const key = button.closest('.score-league').getAttribute('wire:key');
            const open = button.getAttribute('aria-expanded') !== 'true';
            this.expanded[key] = open;
            if (open) window.scoreDays?.expand(button.closest('.score-league'), 'sve', new Set(this.favorites));
            button.setAttribute('aria-expanded', String(open));
        },
        syncBoard() {
            const board = this.$root;
            board.dataset.view = this.activeFilter;
            const filtered = this.activeFilter !== 'sve';
            const saved = new Set(this.favorites);
            for (const button of board.querySelectorAll('.score-league-toggle')) {
                const league = button.closest('.score-league');
                const key = league.getAttribute('wire:key');
                const open = filtered || (this.expanded[key] ?? button.dataset.open === '1');
                if (open) window.scoreDays?.expand(league, this.activeFilter, saved);
                if (button.disabled !== filtered) button.disabled = filtered;
                if (button.getAttribute('aria-expanded') !== String(open)) button.setAttribute('aria-expanded', String(open));
            }
            const selector = saved.size ? '.score-star' : '.score-star[aria-pressed=true]';
            for (const button of board.querySelectorAll(selector)) {
                const pressed = String(saved.has(Number(button.dataset.match)));
                if (button.getAttribute('aria-pressed') !== pressed) button.setAttribute('aria-pressed', pressed);
            }
        }
    }"
    @unless($keepPageTitle ?? false)
    x-effect="document.title = $wire.selectedDate === '{{ $today->toDateString() }}'
        ? ($wire.counts.live ? 'UŽIVO (' + $wire.counts.live + ') | rezultati.net' : pageTitle)
        : $wire.selectedDate.split('-').reverse().join('.') + '. | rezultati.net'"
    @endunless
    x-init="
        syncBoard();
        let focusedMatch = null;
        let needsFullBoard = false;
        $wire.$hook('morph', ({ el, toEl }) => {
            needsFullBoard = window.scoreDays?.restore(el, toEl) === false;
            const active = document.activeElement;
            focusedMatch = el.contains(active) &amp;&amp; active.matches('.match-row-link')
                ? { node: active, href: active.getAttribute('href') } : null;
        });
        $wire.$hook('morphed', () => {
            if (needsFullBoard) $nextTick(() => $wire.$refresh());
            syncBoard();
            const match = focusedMatch; focusedMatch = null;
            $nextTick(() => {
                if (!match || document.activeElement !== document.body) return;
                const target = match.node.isConnected ? match.node
                    : Array.from($root.querySelectorAll('.match-row-link')).find(a => a.getAttribute('href') === match.href);
                if (target?.getAttribute('href') === match.href &amp;&amp; target.getClientRects().length)
                    target.focus({ preventScroll: true });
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

    <div wire:key="score-list-{{ $selectedDate }}">
    @if(empty($fixtures))
        <p class="score-empty">Nema utakmica za odabrani datum.</p>
    @else
        @foreach($filters as $key => [$label, $countKey])
            @if($key !== 'sve' && empty($counts[$countKey]))
                <p class="score-empty" data-empty="{{ $key }}">{{ match($key) {
                    'uzivo' => 'Nema utakmica uživo za odabrani dan.',
                    'zavrseno' => 'Nema završenih utakmica za odabrani dan.',
                    default => 'Nema zakazanih utakmica za odabrani dan.',
                } }}</p>
            @endif
        @endforeach
        <p class="score-empty" data-empty="favoriti">
            Nema omiljenih utakmica za ovaj dan. Označite utakmicu zvjezdicom.
        </p>

        {{ \App\Support\ScoreboardSections::render($selectedDate, $fixtures, $sections ?? null, $compactRows ?? false) }}
    @endif
    </div>
</div>
