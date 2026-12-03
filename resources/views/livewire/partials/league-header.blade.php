@php
    $hub = '/liga/'.$slug;
    $hasHub = \App\Support\LeagueRoute::hasHub($slug);
    $hasSchedule = \App\Support\LeagueRoute::hasSchedule($slug);
    $title = match ($slug) {
        'hnl' => 'SuperSport HNL', 'premijer-liga-bih' => 'Premijer liga BiH',
        'superliga-srbija' => 'Super liga Srbije', 'prva-liga-srbija' => 'Prva liga Srbije',
        'first-nl-hrvatska' => 'Prva NL', 'hnl-2' => 'Druga NL', 'prva-liga-fbih' => 'Prva liga FBiH',
        'prva-liga-rs' => 'Prva liga RS', 'champions-liga' => 'Liga prvaka',
        'europa-liga' => 'Europska liga', 'konferencijska-liga' => 'Konferencijska liga',
        default => $heading,
    };
    $countryLabel = match ($league->country) {
        'Croatia' => 'Hrvatska', 'Bosnia', 'Bosnia and Herzegovina' => 'Bosna i Hercegovina',
        'Serbia' => 'Srbija', 'Slovenia' => 'Slovenija', 'Macedonia' => 'Sjeverna Makedonija',
        'Montenegro' => 'Crna Gora', 'England' => 'Engleska', 'Spain' => 'Španjolska',
        'Italy' => 'Italija', 'Germany' => 'Njemačka', 'France' => 'Francuska',
        default => in_array($slug, ['champions-liga', 'europa-liga', 'konferencijska-liga'], true) ? 'Europa' : $league->country,
    };
    $links = [];
    if ($hasHub) {
        $links['Tablica'] = $pageName === 'Tablica' ? '#'.($tableAnchor ?? 'tablica') : $hub;
        $links['Utakmice'] = $hub.'#utakmice';
    }
    if ($hasSchedule) {
        $links['Rezultati'] = $hub.'/raspored?prikaz=rezultati';
        $links['Raspored'] = $hub.'/raspored';
    }
    if (\App\Support\LeagueScorerData::available($slug, $league)) {
        $links['Strijelci'] = $hub.'/strijelci';
    }
@endphp
<header class="league-head">
    <div class="league-identity">
        @if($league->logo_url)
            <img class="league-badge" src="{{ $league->logo_url }}" alt="" width="54" height="54" onerror="this.hidden=true">
        @endif
        <div class="league-name">
            <div class="league-country"><a href="/nogomet">Nogomet</a> <span aria-hidden="true">/</span> {{ $countryLabel }}</div>
            <h1 aria-label="{{ trim($title.' '.$pageName.' '.($displaySeason === \App\Support\LeagueSeason::FALLBACK ? '' : $displaySeason)) }}">{{ $title }}</h1>
        </div>
        @if(!empty($archiveLink))
            <details class="league-seasons" x-data @click.outside="$el.open = false" @keydown.escape="$el.open = false; $el.querySelector('summary').focus()">
                <summary aria-label="Odabir sezone, {{ $displaySeason }}">{{ $displaySeason }}</summary>
                <nav aria-label="Odabir sezone">
                    <a href="{{ $currentLink }}" @if(!$inArchive) aria-current="true" @endif>{{ $currentLabel }}</a>
                    <a href="{{ $archiveLink }}" @if($inArchive) aria-current="true" @endif>{{ $archiveText }}</a>
                </nav>
            </details>
        @elseif($displaySeason !== \App\Support\LeagueSeason::FALLBACK)
            <span class="league-season">{{ $displaySeason }}</span>
        @endif
    </div>
    <nav class="league-links" aria-label="Sadržaj lige"
         x-data="{ matches: location.hash === '#utakmice' }" @hashchange.window="matches = location.hash === '#utakmice'">
        @foreach($links as $label => $href)
            <a href="{{ $href }}" @if($label === $pageName) aria-current="page" @endif
                @if($pageName === 'Tablica' && in_array($label, ['Tablica', 'Utakmice'], true))
                    :aria-current="matches === {{ $label === 'Utakmice' ? 'true' : 'false' }} ? 'location' : null"
                @endif
            >{{ $label }}</a>
        @endforeach
    </nav>
</header>
