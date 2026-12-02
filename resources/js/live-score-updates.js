// Echo can finish loading after Livewire mounts. Subscribe once the client is
// ready, and read committed scores through the same component as the first render.
export function watchLiveScores({ initEcho, channelName, active, matches, refresh }) {
    let stopped = false;
    let connecting = false;
    let channel;
    let echo;
    let timer;
    let busy = false;
    let lastRead = Date.now();
    let dirty = false;

    function scheduleRead() {
        if (stopped || !active()) return;
        dirty = true;
        if (timer || busy) return;
        // A provider batch can broadcast dozens of matches within a second.
        const delay = Math.max(500, lastRead + 10000 - Date.now());
        timer = setTimeout(async () => {
            timer = null;
            if (stopped || !active()) return;
            dirty = false;
            busy = true;
            lastRead = Date.now();
            try {
                await refresh();
            } catch {
                // Retry from committed data on the next event or catch-up tick.
            } finally {
                busy = false;
                if (dirty) scheduleRead();
            }
        }, delay);
    }

    async function check() {
        if (stopped || !active()) return;
        // Also catches updates missed during a disconnect or a background tab.
        if (Date.now() - lastRead >= 60000) scheduleRead();
        if (channel || connecting) return;
        connecting = true;
        try {
            echo = await initEcho();
            if (!stopped && echo) {
                channel = echo.channel(channelName);
                let joined = false;
                channel.subscribed(() => {
                    if (joined || Date.now() - lastRead >= 10000) scheduleRead();
                    joined = true;
                });
                channel.listen('.score.updated', event => {
                    if (matches(event)) scheduleRead();
                });
            }
        } catch {
            // The periodic read still works if the socket client cannot load.
        } finally {
            connecting = false;
        }
    }

    function resume() {
        scheduleRead();
        check();
    }

    check();
    const interval = setInterval(check, 15000);
    document.addEventListener('visibilitychange', resume);
    window.addEventListener('online', resume);
    return () => {
        stopped = true;
        clearTimeout(timer);
        clearInterval(interval);
        document.removeEventListener('visibilitychange', resume);
        window.removeEventListener('online', resume);
        if (channel) echo.leaveChannel(channelName);
    };
}
