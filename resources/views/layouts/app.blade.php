<!DOCTYPE html>
<html lang="bs" class="h-full overflow-x-hidden">
<head>
    @php
        $schemaBlocks   = $schemaBlocks ?? [];
        $canonicalUrl   = $canonicalUrl ?? url()->current();
        $robots          = $robots ?? 'index, follow';
        $showCanonical   = $showCanonical ?? true;
        $resolvedTitle  = $metaTitle ?? null;
        $resolvedDesc   = $metaDescription ?? null;
        $resolvedImage  = ($ogImage ?? null) ?: asset('images/og/default.jpg');
    @endphp
    <meta charset="UTF-8">
    {{-- Performance: preconnect & DNS prefetch --}}
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="dns-prefetch" href="https://media.api-sports.io">
    <link rel="dns-prefetch" href="https://www.googletagmanager.com">
    <link rel="dns-prefetch" href="https://connect.facebook.net">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $resolvedTitle ?: $__env->yieldContent('title', 'Rezultati uživo | Nogomet, HNL, Liga prvaka — rezultati.net') }}</title>
    <meta name="description" content="{{ $resolvedDesc ?: $__env->yieldContent('meta_description', 'Pratite live rezultate na rezultati.net') }}">
    <meta name="robots" content="{{ $robots }}">
    @if($showCanonical)
        <link rel="canonical" href="{{ $canonicalUrl }}">
    @endif
    <meta property="og:title" content="{{ $resolvedTitle ?? 'Rezultati uživo — rezultati.net' }}">
    <meta property="og:description" content="{{ $resolvedDesc ?? 'Pratite live rezultate na rezultati.net' }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta property="og:image" content="{{ $resolvedImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:locale" content="bs_BA">
    <meta property="og:site_name" content="rezultati.net">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#CCFF00">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Rezultati">
    {{-- Installation fetches the offline homepage. Let the first board load first. --}}
    <script>
        if ('serviceWorker' in navigator) {
            const registerWorker = () => navigator.serviceWorker.register('/sw.js');
            @if(request()->is('/', 'jucer', 'sutra', 'nogomet'))
                window.addEventListener('load', registerWorker, { once: true });
            @else
                registerWorker();
            @endif
        }
    </script>

    {{-- Instrument Sans from Google Fonts with font-display: swap --}}
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;600;700;800;900&display=swap" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;600;700;800;900&display=swap"></noscript>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <style>[x-cloak] { display: none !important; }</style>
    <script>
        function loadAnalytics() {
            window.dataLayer = window.dataLayer || [];
            function gtag(){window.dataLayer.push(arguments);}
            window.gtag = gtag;
            gtag("js", new Date());
            gtag("config", "G-854YSPE0YX", {"transport_type": "beacon", "anonymize_ip": true});
            var s = document.createElement("script");
            s.async = true;
            s.src = "https://www.googletagmanager.com/gtag/js?id=G-854YSPE0YX";
            document.head.appendChild(s);
        }
        window.addEventListener("load", function() {
            loadAnalytics();
        });
    </script>
    <style>
        .league-scroll::-webkit-scrollbar { display: none; }
        .league-scroll { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:site" content="@rezultatinet">
    <meta name="twitter:title" content="{{ $resolvedTitle ?? 'Rezultati uživo — rezultati.net' }}">
    <meta name="twitter:description" content="{{ $resolvedDesc ?? 'Pratite live rezultate na rezultati.net' }}">
    <meta name="twitter:image" content="{{ $resolvedImage }}">
    @verbatim
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebSite",
      "url": "https://rezultati.net",
      "name": "rezultati.net",
      "description": "Live rezultati nogometa, košarke i tenisa za Balkan region",
      "potentialAction": {
        "@type": "SearchAction",
        "target": "https://rezultati.net/pretraga?q={search_term_string}",
        "query-input": "required name=search_term_string"
      }
    }
    </script>
    @endverbatim
    @foreach($schemaBlocks as $schemaBlock)
    <script type="application/ld+json"@if(!empty($roundPage)) data-round-schema @endif>
    {!! $schemaBlock !!}
    </script>
    @endforeach
    @stack('schema')
    <!-- RSS Auto-discovery -->
    <link rel="alternate" type="application/rss+xml" title="rezultati.net RSS Feed" href="{{ url('/feed') }}">
    {{-- OneSignal Web Push --}}
    <script>
        window.OneSignalDeferred = window.OneSignalDeferred || [];
        OneSignalDeferred.push(async function(OneSignal) {
            await OneSignal.init({
                appId: "{{ config('services.onesignal.app_id') }}",
                notifyButton: {
                    enable: false,
                },
                promptOptions: {
                    slidedown: {
                        prompts: [
                            {
                                type: "push",
                                autoPrompt: true,
                                delay: {
                                    pageViews: 2,
                                    timeDelay: 5
                                },
                                text: {
                                    actionMessage: "Želite li primati obavijesti o live rezultatima i golovima?",
                                    acceptButton: "Da, želim!",
                                    cancelButton: "Možda kasnije"
                                }
                            }
                        ]
                    }
                }
            });
        });
    </script>
    {{-- Queue initialization first. A slow push SDK must not delay board startup. --}}
    <script src="https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js" {{ request()->is('/', 'jucer', 'sutra', 'nogomet') ? 'async' : 'defer' }}></script>
</head>
<body class="bg-[#0f0f0f] text-white font-sans min-h-full overflow-x-hidden">

    {{-- TOP NAV --}}
    <nav class="bg-[#1a1a1a] border-b border-[#2a2a2a] sticky top-0 z-50 max-w-full overflow-x-hidden" x-data="{ mobileOpen: false }">
        <div class="max-w-7xl mx-auto px-4">
            <div class="flex items-center justify-between h-14">
                <a href="/" class="flex items-center gap-1 flex-shrink-0">
                    <span class="text-[#CCFF00] font-black text-xl tracking-tight">rezultati</span><span class="text-white font-black text-xl tracking-tight">.net</span>
                </a>
                <div class="hidden md:flex items-center gap-1">
                    <a href="/nogomet" class="px-3 py-1.5 rounded-full text-xs font-bold transition {{ request()->is('nogomet') ? 'bg-[#CCFF00] text-black' : 'text-gray-400 hover:text-white' }}">
                        Fudbal
                    </a>
                    <a href="/kosarka" class="px-3 py-1.5 rounded-full text-xs font-bold transition {{ request()->is('kosarka*') ? 'bg-[#CCFF00] text-black' : 'text-gray-400 hover:text-white' }}">
                        Košarka
                    </a>
                    <a href="/tenis" class="px-3 py-1.5 rounded-full text-xs font-bold transition {{ request()->is('tenis*') ? 'bg-[#CCFF00] text-black' : 'text-gray-400 hover:text-white' }}">
                        Tenis
                    </a>
                    <a href="/blog" class="px-3 py-1.5 rounded-full text-xs font-bold transition {{ request()->is('blog*') ? 'bg-[#CCFF00] text-black' : 'text-gray-400 hover:text-white' }}">
                        Blog
                    </a>
                </div>
                <div class="flex items-center gap-1">
                    <a href="/pretraga" class="text-gray-400 hover:text-white transition p-2 rounded-lg hover:bg-[#2a2a2a]" title="Pretraga">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                        </svg>
                    </a>
                    <button @click="mobileOpen = !mobileOpen"
                            class="md:hidden p-2 text-gray-400 hover:text-white transition rounded-lg hover:bg-[#2a2a2a]"
                            aria-label="Meni">
                        <svg x-show="!mobileOpen" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                        <svg x-show="mobileOpen" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="display:none">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        {{-- MOBILE DROPDOWN MENU --}}
        <div x-show="mobileOpen"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 -translate-y-1"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 -translate-y-1"
             @click.away="mobileOpen = false"
             class="md:hidden bg-[#1a1a1a] border-t border-[#2a2a2a] shadow-xl"
             style="display:none">
            <nav class="flex flex-col py-2 max-w-7xl mx-auto px-4">
                <a href="/nogomet" @click="mobileOpen = false"
                   class="flex items-center gap-3 px-3 py-3 rounded-lg text-sm font-semibold transition {{ request()->is('nogomet') ? 'text-[#CCFF00] bg-[#2a2a2a]' : 'text-gray-300 hover:text-white hover:bg-[#2a2a2a]' }}">
                    <span class="text-lg">⚽</span> Fudbal
                </a>
                <a href="/kosarka" @click="mobileOpen = false"
                   class="flex items-center gap-3 px-3 py-3 rounded-lg text-sm font-semibold transition {{ request()->is('kosarka*') ? 'text-[#CCFF00] bg-[#2a2a2a]' : 'text-gray-300 hover:text-white hover:bg-[#2a2a2a]' }}">
                    <span class="text-lg">🏀</span> Košarka
                </a>
                <a href="/tenis" @click="mobileOpen = false"
                   class="flex items-center gap-3 px-3 py-3 rounded-lg text-sm font-semibold transition {{ request()->is('tenis*') ? 'text-[#CCFF00] bg-[#2a2a2a]' : 'text-gray-300 hover:text-white hover:bg-[#2a2a2a]' }}">
                    <span class="text-lg">🎾</span> Tenis
                </a>
                <a href="/blog" @click="mobileOpen = false"
                   class="flex items-center gap-3 px-3 py-3 rounded-lg text-sm font-semibold transition {{ request()->is('blog*') ? 'text-[#CCFF00] bg-[#2a2a2a]' : 'text-gray-300 hover:text-white hover:bg-[#2a2a2a]' }}">
                    <span class="text-lg">📝</span> Blog
                </a>
                <a href="/igraci/balkan" @click="mobileOpen = false"
                   class="flex items-center gap-3 px-3 py-3 rounded-lg text-sm font-semibold transition {{ request()->is('igraci/balkan*') ? 'text-[#CCFF00] bg-[#2a2a2a]' : 'text-gray-300 hover:text-white hover:bg-[#2a2a2a]' }}">
                    <span class="text-lg">🌍</span> Balkanci u EU
                </a>
                <a href="/strijelci" @click="mobileOpen = false"
                   class="flex items-center gap-3 px-3 py-3 rounded-lg text-sm font-semibold transition {{ request()->is('strijelci*') ? 'text-[#CCFF00] bg-[#2a2a2a]' : 'text-gray-300 hover:text-white hover:bg-[#2a2a2a]' }}">
                    <span class="text-lg">🥇</span> Strijelci
                </a>
                <div class="border-t border-[#2a2a2a] my-1"></div>
                <a href="/pretraga" @click="mobileOpen = false"
                   class="flex items-center gap-3 px-3 py-3 rounded-lg text-sm font-semibold text-gray-300 hover:text-white hover:bg-[#2a2a2a] transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                    </svg> Pretraga
                </a>
            </nav>
        </div>

        {{-- MOBILE LEAGUE SCROLL BAR --}}
        <div class="lg:hidden border-t border-[#2a2a2a] overflow-x-auto league-scroll">
            <div class="flex items-center gap-1 px-3 py-2 w-max">
                <span class="text-gray-600 text-xs mr-1 flex-shrink-0">Lige:</span>
                <a href="/liga/hnl" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/hnl') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇭🇷 HNL
                </a>
                @if(request()->is('/', 'nogomet') && \App\Support\LeagueScorerData::hnlAvailable())
                    <a href="/liga/hnl/strijelci" class="px-3 py-2 rounded-full text-xs font-semibold text-[#CCFF00]">Strijelci HNL-a</a>
                @endif
                <a href="/liga/first-nl-hrvatska" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/first-nl-hrvatska') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇭🇷 Prva NL
                </a>
                <a href="/liga/hnl-2" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/hnl-2') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇭🇷 HNL 2
                </a>
                <a href="/liga/superliga-srbija" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/superliga-srbija') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇷🇸 Superliga
                </a>
                <a href="/liga/prva-liga-srbija" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/prva-liga-srbija') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇷🇸 Prva Liga
                </a>
                <a href="/liga/premijer-liga-bih" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/premijer-liga-bih') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇧🇦 Premijer Liga
                </a>
                <a href="/liga/prva-liga-fbih" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/prva-liga-fbih') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇧🇦 Prva liga FBiH
                </a>
                <a href="/liga/prva-liga-rs" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/prva-liga-rs') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇧🇦 Prva liga RS
                </a>
                <a href="/liga/snl" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/snl') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇸🇮 SNL
                </a>
                <a href="/liga/prva-liga-crne-gore" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/prva-liga-crne-gore') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇲🇪 Crna Gora
                </a>
                <a href="/liga/prva-liga-makedonije" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/prva-liga-makedonije') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇲🇰 Makedonija
                </a>
                <a href="/liga/superliga-kosova" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/superliga-kosova') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇽🇰 Kosovo
                </a>
                <a href="/liga/champions-liga" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/champions-liga') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    ⭐ Champions Liga
                </a>
                <a href="/liga/europa-liga" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/europa-liga') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🔶 Europa Liga
                </a>
                <a href="/liga/konferencijska-liga" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/konferencijska-liga') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    ⚪ Konferencijska liga
                </a>
                <a href="/liga/premier-league" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/premier-league') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🏴󠁧󠁢󠁥󠁮󠁧󠁿 Premier League
                </a>
                <a href="/liga/la-liga" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/la-liga') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇪🇸 La Liga
                </a>
                <a href="/liga/bundesliga" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/bundesliga') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇩🇪 Bundesliga
                </a>
                <a href="/liga/serie-a" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/serie-a') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇮🇹 Serie A
                </a>
                <a href="/liga/ligue-1" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold flex-shrink-0 {{ request()->is('liga/ligue-1') ? 'bg-[#CCFF00] text-black' : 'bg-[#2a2a2a] text-gray-300 hover:text-white' }} transition">
                    🇫🇷 Ligue 1
                </a>
            </div>
        </div>
    </nav>


    {{-- Ads temporarily hidden; remove this false guard to restore the preserved integration. --}}
    @if(false)
                {{-- HEADER AFFILIATE BANNER --}}
    <div class="max-w-7xl mx-auto md:px-4 pt-3 pb-1 hidden md:flex justify-center">
        <a href='https://a.meridianbet.ba/c/x2ZG85' target='_blank' rel='noopener sponsored'><img src='/images/banners/meridian-728x90.jpg' alt='Meridianbet' style='display:block;max-width:100%;' loading='lazy'></a>
    </div>

                {{-- MOBILE AFFILIATE BANNER (samo na mobilnom) --}}
    <div class="md:hidden px-3 pb-2 flex justify-center">
        <a href='https://a.meridianbet.ba/c/mN7YdW' target='_blank' rel='noopener sponsored'><img src='/images/banners/meridian-320x50.jpg' alt='Meridianbet' style='display:block;max-width:100%;' loading='lazy'></a>
    </div>
    @endif
    {{-- MAIN LAYOUT --}}
    <div class="max-w-7xl mx-auto md:px-4 py-4 flex gap-4 overflow-x-hidden">

        {{-- LEFT SIDEBAR (desktop only) --}}
        <aside class="hidden lg:block w-56 flex-shrink-0" style="padding-top: 88px">
            <div class="mb-4">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider px-2 mb-2">⚽ Fudbal</p>

                <p class="text-[10px] text-[#CCFF00] font-bold uppercase tracking-wider px-2 mt-3 mb-1">Hrvatska</p>
                <a href="/liga/hnl" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/hnl') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇭🇷 HNL
                </a>
                @if(request()->is('/', 'nogomet') && \App\Support\LeagueScorerData::hnlAvailable())
                    <a href="/liga/hnl/strijelci" class="block px-2 py-2 text-sm text-[#CCFF00] hover:underline">Strijelci HNL-a</a>
                @endif
                <a href="/liga/first-nl-hrvatska" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/first-nl-hrvatska') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇭🇷 Prva NL
                </a>
                <a href="/liga/hnl-2" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/hnl-2') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇭🇷 HNL 2
                </a>

                <p class="text-[10px] text-[#CCFF00] font-bold uppercase tracking-wider px-2 mt-3 mb-1">Srbija</p>
                <a href="/liga/superliga-srbija" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/superliga-srbija') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇷🇸 Superliga
                </a>
                <a href="/liga/prva-liga-srbija" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/prva-liga-srbija') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇷🇸 Prva Liga
                </a>

                <p class="text-[10px] text-[#CCFF00] font-bold uppercase tracking-wider px-2 mt-3 mb-1">Bosna i Hercegovina</p>
                <a href="/liga/premijer-liga-bih" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/premijer-liga-bih') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇧🇦 Premijer Liga
                </a>
                <a href="/liga/prva-liga-fbih" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/prva-liga-fbih') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇧🇦 Prva liga FBiH
                </a>
                <a href="/liga/prva-liga-rs" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/prva-liga-rs') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇧🇦 Prva liga RS
                </a>
                <p class="text-[10px] text-[#CCFF00] font-bold uppercase tracking-wider px-2 mt-3 mb-1">Evropa</p>
                <a href="/liga/champions-liga" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/champions-liga') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    ⭐ Champions Liga
                </a>
                <a href="/liga/europa-liga" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/europa-liga') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🔶 Europa Liga
                </a>
                <a href="/liga/konferencijska-liga" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/konferencijska-liga') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    ⚪ Konferencijska liga
                </a>

                <p class="text-[10px] text-[#CCFF00] font-bold uppercase tracking-wider px-2 mt-3 mb-1">Lige petice</p>
                <a href="/liga/premier-league" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/premier-league') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🏴󠁧󠁢󠁥󠁮󠁧󠁿 Premier League
                </a>
                <a href="/liga/la-liga" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/la-liga') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇪🇸 La Liga
                </a>
                <a href="/liga/bundesliga" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/bundesliga') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇩🇪 Bundesliga
                </a>
                <a href="/liga/serie-a" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/serie-a') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇮🇹 Serie A
                </a>
                <a href="/liga/ligue-1" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/ligue-1') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇫🇷 Ligue 1
                </a>

                <p class="text-[10px] text-[#CCFF00] font-bold uppercase tracking-wider px-2 mt-3 mb-1">Ostale Balkanske</p>
                <a href="/liga/prva-liga-crne-gore" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/prva-liga-crne-gore') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇲🇪 Prva liga CG
                </a>
                <a href="/liga/snl" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/snl') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇸🇮 SNL Slovenija
                </a>
                <a href="/liga/prva-liga-makedonije" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/prva-liga-makedonije') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇲🇰 Prva liga MKD
                </a>
                <a href="/liga/superliga-kosova" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm {{ request()->is('liga/superliga-kosova') ? 'text-[#CCFF00] font-bold' : 'text-gray-300' }}">
                    🇽🇰 Superliga Kosova
                </a>
            </div>

                            <a href="/igraci/balkan" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm text-gray-300 mb-1">
                    🌍 Balkanci u EU
                </a>
                <a href="/blog" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm text-gray-300 mb-1">
                    📝 Blog
                </a>
                <a href="/strijelci" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm text-gray-300 mb-1">
                    ⚽ Strijelci
                </a>
                <a href="/sudija" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm text-gray-300 mb-1">
                    🏁 Sudije
                </a>

            
            <x-affiliate-banner ad-slot="sidebar-1" extra-class="my-4" />

<div class="mb-4">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider px-2 mb-2">🏀 Kosarka</p>
                <a href="/kosarka" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm text-gray-300">ABA Liga</a>
                <a href="/kosarka" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm text-gray-300">NBA</a>
                <a href="/kosarka" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm text-gray-300">EuroLeague</a>
            </div>

            <div>
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider px-2 mb-2">🎾 Tenis</p>
                <a href="/tenis" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm text-gray-300">ATP</a>
                <a href="/tenis" class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-[#1a1a1a] transition text-sm text-gray-300">WTA</a>
            </div>
        </aside>

        {{-- MAIN CONTENT --}}
        <main class="flex-1 min-w-0">
            @hasSection('content')
                @yield('content')
            @else
                {{ $slot }}
            @endif
        </main>

        {{-- RIGHT AFFILIATE SIDEBAR (desktop only) --}}
        <aside class="hidden lg:block w-64 flex-shrink-0">
            <div class="sticky top-[80px]">
                <!-- affiliate sidebar -->

    {{-- Ads temporarily hidden; remove this false guard to restore the preserved integration. --}}
    @if(false)
                                                {{-- Affiliate banner 300x250 --}}
                <div class="mb-4">
                    <a href='https://a.meridianbet.ba/c/562fgm' target='_blank' rel='noopener sponsored'><img src='/images/banners/meridian-300x250.jpg' alt='Meridianbet' style='display:block;max-width:100%;' loading='lazy'></a>
                </div>

    @endif
                <!-- Facebook Page Widget -->
                <div class="rounded-lg overflow-hidden mb-4" id="fb-page-wrapper" style="display:none;">
                  <div class="fb-page"
                    data-href="https://www.facebook.com/rezultatinet"
                    data-tabs=""
                    data-width=""
                    data-height="130"
                    data-small-header="true"
                    data-adapt-container-width="true"
                    data-hide-cover="false"
                    data-show-facepile="true">
                  </div>
                </div>

                <a href="https://www.facebook.com/rezultatinet"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="flex items-center justify-center gap-2 w-full bg-[#1877F2] hover:bg-[#1461c8] text-white text-sm font-semibold py-2 px-4 rounded-lg transition-colors mb-4">
                  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="white">
                    <path d="M24 12.073C24 5.405 18.627 0 12 0S0 5.405 0 12.073C0 18.1 4.388 23.094 10.125 24v-8.437H7.078v-3.49h3.047V9.41c0-3.025 1.792-4.697 4.533-4.697 1.312 0 2.686.235 2.686.235v2.97h-1.513c-1.491 0-1.956.93-1.956 1.874v2.25h3.328l-.532 3.49h-2.796V24C19.612 23.094 24 18.1 24 12.073z"/>
                  </svg>
                  Prati nas na Facebooku
                </a>
            </div>
        </aside>

    </div>


    {{-- Ads temporarily hidden; remove this false guard to restore the preserved integration. --}}
    @if(false)
            {{-- PRE-FOOTER AFFILIATE BANNER --}}
    <div class="px-4 pb-4 flex justify-center">
        <div class="hidden md:block"><a href='https://a.meridianbet.ba/c/x2ZG85' target='_blank' rel='noopener sponsored'><img src='/images/banners/meridian-728x90.jpg' alt='Meridianbet' style='display:block;max-width:100%;' loading='lazy'></a></div><div class="md:hidden"><a href='https://a.meridianbet.ba/c/kZJd7Y' target='_blank' rel='noopener sponsored'><img src='/images/banners/meridian-320x100.jpg' alt='Meridianbet' style='display:block;max-width:100%;' loading='lazy'></a></div>
    </div>
    @endif
    <footer class="border-t border-[#2a2a2a] mt-12 py-6 text-center text-gray-500 text-sm">
        <p>&copy; {{ date('Y') }} rezultati.net &mdash; Rezultati uzivo</p>
        <p class="mt-1 text-xs opacity-60">18+ | Kladenje moze biti stetno za zdravlje. Igrajte odgovorno.</p>
        <div class="mt-3 flex items-center justify-center gap-4 text-xs text-gray-400">
            <a href="/o-nama" class="hover:text-white transition">O nama</a>
            <span class="text-gray-700">|</span>
            <a href="/kontakt" class="hover:text-white transition">Kontakt</a>
            <span class="text-gray-700">|</span>
            <a href="/pravila-privatnosti" class="hover:text-white transition">Privatnost</a>
            <span class="text-gray-700">|</span>
            <a href="/kolacici" class="hover:text-white transition">Kolačići</a>
        </div>
    </footer>
    {{-- Ads temporarily hidden; remove this false guard to restore the preserved integration. --}}
    @if(false)
    {{-- MERIDIAN POPUP BANNER --}}
    <div id="meridian-popup" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,0.7);align-items:center;justify-content:center;">
        <div style="position:relative;max-width:320px;width:90%;">
            <button onclick="closeMeridianPopup()" style="position:absolute;top:-12px;right:-12px;width:28px;height:28px;background:#1a1a1a;border:2px solid #3a3a3a;border-radius:50%;color:#fff;font-size:16px;line-height:1;cursor:pointer;z-index:1;">&times;</button>
            <a href='https://a.meridianbet.ba/c/562fgm' target='_blank' rel='noopener sponsored' onclick="closeMeridianPopup()">
                <img src='/images/banners/meridian-300x250.jpg' alt='Meridianbet' style='display:block;width:100%;border-radius:8px;' loading='eager'>
            </a>
        </div>
    </div>
    <script>
        function closeMeridianPopup() {
            document.getElementById('meridian-popup').style.display = 'none';
            sessionStorage.setItem('meridian_popup_shown', '1');
        }
        window.addEventListener('load', function() {
            if (!sessionStorage.getItem('meridian_popup_shown')) {
                setTimeout(function() {
                    var p = document.getElementById('meridian-popup');
                    if (p) p.style.display = 'flex';
                }, 5000);
            }
        });
    </script>


    @endif
    {{-- COOKIE CONSENT BANNER --}}
    <div x-data="{
            show: false,
            init() { if (!localStorage.getItem('rn_cookie_consent')) this.show = true; },
            accept() { localStorage.setItem('rn_cookie_consent','accepted'); this.show = false; loadAnalytics(); },
            reject() { localStorage.setItem('rn_cookie_consent','rejected'); this.show = false; }
        }"
        x-show="show"
        x-cloak
        x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-4"
        x-transition:enter-end="opacity-100 translate-y-0"
        class="fixed bottom-0 left-0 right-0 z-50 bg-[#1a1a1a] border-t border-[#2a2a2a] shadow-2xl p-4">
        <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-start sm:items-center gap-3">
            <p class="text-sm text-gray-300 flex-1">
                Koristimo analitičke kolačiće (Google Analytics) da bismo poboljšali naše usluge.
                <a href="/kolacici" class="text-[#CCFF00] underline hover:no-underline">Više o kolačićima</a>
            </p>
            <div class="flex gap-2 flex-shrink-0">
                <button @click="reject()"
                    class="px-4 py-2 text-xs font-semibold text-gray-400 border border-[#3a3a3a] rounded-lg hover:border-gray-500 hover:text-white transition">
                    Samo nužni
                </button>
                <button @click="accept()"
                    class="px-4 py-2 text-xs font-semibold bg-[#CCFF00] text-black rounded-lg hover:brightness-110 transition">
                    Prihvati sve
                </button>
            </div>
        </div>
    </div>

    @livewireScripts
    <!-- Facebook SDK — deferred to not block render -->
    <div id="fb-root"></div>
    <script>
    // Load Facebook SDK after page load to avoid render blocking
    window.addEventListener("load", function() {
        setTimeout(function() {
            window.fbAsyncInit = function() {
                FB.init({ xfbml: true, version: 'v19.0' });
                FB.Event.subscribe('xfbml.render', function() {
                    var w = document.getElementById('fb-page-wrapper');
                    if (w) w.style.display = '';
                });
            };
            var s = document.createElement("script");
            s.async = true;
            s.defer = true;
            s.crossOrigin = "anonymous";
            s.src = "https://connect.facebook.net/bs_BA/sdk.js#xfbml=1&version=v19.0";
            document.body.appendChild(s);
        }, 3000);
    });
    </script>
</body>
</html>
