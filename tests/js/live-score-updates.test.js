import assert from 'node:assert/strict';
import test from 'node:test';
import { watchLiveScores } from '../../resources/js/live-score-updates.js';

function setup(t, initDelay = Promise.resolve()) {
    t.mock.timers.enable({ apis: ['Date', 'setTimeout', 'setInterval'], now: 100000 });
    globalThis.document = new EventTarget();
    globalThis.window = new EventTarget();
    const state = { visible: true, reads: 0, subscriptions: 0, leaves: 0 };
    const channel = {
        subscribed(callback) { state.joined = callback; },
        listen(name, callback) {
            assert.equal(name, '.score.updated');
            state.event = callback;
        },
    };
    const echo = {
        channel(name) {
            assert.equal(name, 'live-scores');
            state.subscriptions++;
            return channel;
        },
        leaveChannel() { state.leaves++; },
    };
    state.stop = watchLiveScores({
        initEcho: () => initDelay.then(() => echo),
        channelName: 'live-scores',
        active: () => state.visible,
        matches: event => event.match_day === '2026-12-02',
        refresh: () => { state.reads++; return state.request; },
    });
    t.after(() => { state.stop(); delete globalThis.document; delete globalThis.window; });
    return state;
}

const settle = () => new Promise(resolve => setImmediate(resolve));

test('a late subscription receives the named event and coalesces a batch during an in-flight read', async t => {
    const state = setup(t);
    await settle();
    state.event({ match_day: '2026-12-01' });
    t.mock.timers.tick(10000);
    assert.equal(state.reads, 0);
    let finish;
    state.request = new Promise(resolve => { finish = resolve; });
    for (let i = 0; i < 40; i++) state.event({ match_day: '2026-12-02' });
    t.mock.timers.tick(500);
    assert.equal(state.reads, 1);
    state.event({ match_day: '2026-12-02' });
    t.mock.timers.tick(10000);
    assert.equal(state.reads, 1);
    finish();
    await settle();
    t.mock.timers.tick(500);
    assert.equal(state.reads, 2);
    assert.equal(state.subscriptions, 1);
});

test('a visible page catches up without socket events and a hidden page does no reads', async t => {
    const state = setup(t);
    await settle();
    state.visible = false;
    t.mock.timers.tick(65000);
    assert.equal(state.reads, 0);
    state.visible = true;
    document.dispatchEvent(new Event('visibilitychange'));
    t.mock.timers.tick(500);
    assert.equal(state.reads, 1);
    await settle();
    t.mock.timers.tick(65000);
    t.mock.timers.tick(500);
    assert.equal(state.reads, 2);
});

test('unmounting before Echo loads does not leave a stale channel or timer', async t => {
    let ready;
    const state = setup(t, new Promise(resolve => { ready = resolve; }));
    state.stop();
    ready();
    await settle();
    t.mock.timers.tick(120000);
    assert.equal(state.subscriptions, 0);
    assert.equal(state.reads, 0);
});

test('returning to the tab and going online catch up before the idle poll', async t => {
    const state = setup(t);
    await settle();
    state.visible = false;
    document.dispatchEvent(new Event('visibilitychange'));
    t.mock.timers.tick(20000);
    window.dispatchEvent(new Event('online'));
    assert.equal(state.reads, 0);
    state.visible = true;
    document.dispatchEvent(new Event('visibilitychange'));
    window.dispatchEvent(new Event('online'));
    t.mock.timers.tick(500);
    assert.equal(state.reads, 1);
    await settle();
    t.mock.timers.tick(20000);
    window.dispatchEvent(new Event('online'));
    t.mock.timers.tick(500);
    assert.equal(state.reads, 2);
    await settle();
    state.stop();
    window.dispatchEvent(new Event('online'));
    t.mock.timers.tick(60000);
    assert.equal(state.reads, 2);
});

test('a renewed socket subscription recovers missed scores without another score event', async t => {
    const state = setup(t);
    await settle();
    state.joined();
    t.mock.timers.tick(20000);
    assert.equal(state.reads, 0);
    state.joined();
    t.mock.timers.tick(500);
    assert.equal(state.reads, 1);
});
