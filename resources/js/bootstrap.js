import axios from 'axios';
import { watchLiveScores } from './live-score-updates';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

// Laravel Echo + Pusher — dynamic import (non-blocking)
// Starts loading immediately but doesn't block initial render
// since app.js itself is loaded as type="module" (deferred)
window._echoPromise = null;

window.initEcho = function() {
    if (window.Echo) return Promise.resolve(window.Echo);
    if (!import.meta.env.VITE_REVERB_APP_KEY) return Promise.resolve(null);
    if (window._echoPromise) return window._echoPromise;

    window._echoPromise = Promise.all([
        import('laravel-echo'),
        import('pusher-js'),
    ]).then(([{ default: Echo }, { default: Pusher }]) => {
        window.Pusher = Pusher;
        window.Echo = new Echo({
            broadcaster: 'reverb',
            key: import.meta.env.VITE_REVERB_APP_KEY,
            wsHost: import.meta.env.VITE_REVERB_HOST,
            wsPort: import.meta.env.VITE_REVERB_PORT ?? 8080,
            wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
            forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
            enabledTransports: ['ws', 'wss'],
        });
        return window.Echo;
    }).catch(error => {
        window._echoPromise = null;
        throw error;
    });

    return window._echoPromise;
};

customElements.define('live-score-feed', class extends HTMLElement {
    connectedCallback() {
        const owner = this.closest('[wire\\:id]');
        if (!owner || this.stop) return;
        this.stop = watchLiveScores({
            initEcho: window.initEcho,
            channelName: this.dataset.channel,
            active: () => !document.hidden && Date.now() >= Number(this.dataset.from || 0) * 1000
                && (!this.dataset.until || Date.now() < Number(this.dataset.until) * 1000),
            matches: event => !this.dataset.day || !event.match_day || event.match_day === this.dataset.day,
            refresh: () => window.Livewire?.find(owner.getAttribute('wire:id'))?.$call(this.dataset.action),
        });
    }

    disconnectedCallback() {
        this.stop?.();
        this.stop = null;
    }
});
