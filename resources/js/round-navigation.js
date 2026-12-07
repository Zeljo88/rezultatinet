// Direct links remain usable without JavaScript. Only the league panel changes.
const panel = document.querySelector('[data-round-page]');
const schema = document.querySelector('[data-round-schema]');
if (panel && schema && window.fetch && window.AbortController) install(panel);

function install(initial) {
    let board = initial;
    let current = location.href;
    let sequence = 0;
    let timer;
    const cache = new Map();
    // A quick Back or reverse arrow should be as cheap as revisiting a
    // fetched round. Give the original server-rendered panel the same expiry.
    cache.set(current, {
        time: 0,
        promise: Promise.resolve({
            html: initial.outerHTML,
            meta: {
                metaTitle: document.title,
                metaDescription: document.querySelector('meta[name=description]').content,
                robots: document.querySelector('meta[name=robots]').content,
                canonicalUrl: document.querySelector('link[rel=canonical]').href,
                schemaBlocks: [schema.textContent],
            },
        }),
    });
    const status = document.createElement('div');
    status.className = 'round-status';
    status.setAttribute('role', 'status');
    board.before(status);

    function target(event) {
        const link = event.target.closest('a[href]');
        if (!link || !board.contains(link) || link.target || link.hasAttribute('download')) return;
        const url = new URL(link.href);
        if (url.origin === location.origin && url.pathname === location.pathname && !url.hash
            && !url.searchParams.has('_round')) return url.href;
    }

    function limited() {
        const net = navigator.connection;
        return net?.saveData || ['slow-2g', '2g', '3g'].includes(net?.effectiveType);
    }

    // Share in-flight requests with taps. Keep only a few recent responses in
    // this tab, including the reverse direction, and never persist score data.
    function load(href) {
        const hit = cache.get(href);
        if (hit && performance.now() - hit.time < 10000) return hit.promise;
        const url = new URL(href);
        url.searchParams.set('_round', '1');
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        const entry = { time: performance.now() };
        entry.promise = fetch(url, {
            headers: { Accept: 'application/json' }, cache: 'no-store', signal: controller.signal,
        }).then(async response => {
            if (response.redirected) return { redirect: response.url };
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw Error('Round unavailable');
            const data = await response.json();
            if (!data.html || !data.meta?.metaTitle || !data.meta.schemaBlocks?.[0]
                || new URL(data.meta.canonicalUrl).pathname !== location.pathname) throw Error('Invalid round');
            return data;
        }).catch(error => {
            if (cache.get(href) === entry) cache.delete(href);
            throw error;
        }).finally(() => clearTimeout(timeout));
        cache.delete(href);
        cache.set(href, entry);
        if (cache.size > 4) cache.delete(cache.keys().next().value);
        return entry.promise;
    }

    function prepare() {
        clearTimeout(timer);
        timer = setTimeout(() => {
            const next = board.querySelector('.result-rounds a[rel=next]');
            if (next && !document.hidden && !limited()) load(next.href).catch(() => {});
        }, 180);
    }

    function updateHead(meta) {
        document.title = meta.metaTitle;
        document.querySelector('link[rel=canonical]').href = meta.canonicalUrl;
        for (const [selector, value] of [
            ['meta[name=description],meta[property="og:description"],meta[name="twitter:description"]', meta.metaDescription],
            ['meta[property="og:title"],meta[name="twitter:title"]', meta.metaTitle],
            ['meta[property="og:url"]', meta.canonicalUrl],
            ['meta[name=robots]', meta.robots],
        ]) {
            for (const tag of document.querySelectorAll(selector)) tag.content = value;
        }
        schema.textContent = meta.schemaBlocks[0];
    }

    async function visit(href, back = false) {
        const request = ++sequence;
        clearTimeout(timer);
        status.replaceChildren();
        board.setAttribute('aria-busy', 'true');
        const loading = setTimeout(() => {
            if (sequence === request) status.textContent = 'Učitavanje kola…';
        }, 150);
        try {
            const data = await load(href);
            if (sequence !== request) return;
            if (data.redirect) {
                location.assign(data.redirect);
                return;
            }
            const template = document.createElement('template');
            template.innerHTML = data.html.trim();
            const next = template.content.firstElementChild;
            if (!next?.matches('[data-round-page]') || !next.querySelector('h1')) throw Error('Missing round');
            if (!back && location.href !== href) {
                history.replaceState({ ...history.state, roundScroll: scrollY }, '', location.href);
                history.pushState({ roundScroll: null }, '', href);
            }
            current = href;
            board.replaceWith(next);
            board = next;
            updateHead(data.meta);
            const nav = board.querySelector('.result-rounds');
            const focus = nav?.querySelector('summary') ?? board.querySelector('h1');
            if (!focus.matches('summary')) focus.tabIndex = -1;
            focus.focus({ preventScroll: true });
            if (back && Number.isFinite(history.state?.roundScroll)) {
                window.scrollTo({ top: history.state.roundScroll, behavior: 'instant' });
            } else if (nav && (nav.getBoundingClientRect().top < 64 || nav.getBoundingClientRect().bottom > innerHeight)) {
                nav.scrollIntoView({ block: 'start', behavior: 'instant' });
            }
            status.textContent = '';
            prepare();
        } catch {
            if (sequence !== request) return;
            if (back || location.href !== current) {
                location.reload();
                return;
            }
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.textContent = 'Pokušaj ponovno';
            retry.onclick = () => visit(href);
            const direct = document.createElement('a');
            direct.href = href;
            direct.textContent = 'Otvori stranicu';
            status.replaceChildren('Kolo se nije učitalo. ', retry, ' ', direct);
            retry.focus();
        } finally {
            clearTimeout(loading);
            if (sequence === request) board.removeAttribute('aria-busy');
        }
    }

    document.addEventListener('pointerdown', event => {
        const href = target(event);
        if (href && event.button === 0 && !limited()) load(href).catch(() => {});
    });
    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const href = target(event);
        if (!href) return;
        event.preventDefault();
        visit(href);
    });
    window.addEventListener('popstate', () => {
        if (location.href.split('#')[0] !== current.split('#')[0]) {
            visit(location.href, true);
        } else {
            // Back followed immediately by Forward can return to the still
            // displayed panel before the first request finishes.
            ++sequence;
            current = location.href;
            board.removeAttribute('aria-busy');
            status.replaceChildren();
        }
    });
    window.addEventListener('pagehide', () => {
        ++sequence;
        clearTimeout(timer);
        cache.clear();
        board.removeAttribute('aria-busy');
        status.replaceChildren();
    });
    prepare();
}
