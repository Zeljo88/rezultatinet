import test from 'node:test';
import assert from 'node:assert/strict';
import { scoreDays } from '../../resources/js/score-days.js';

test('deferred crests follow filters and favourites without replacing team links or duplicating images', t => {
    const previous = globalThis.document;
    t.after(() => {
        if (previous === undefined) delete globalThis.document;
        else globalThis.document = previous;
    });
    globalThis.document = { createElement: tag => ({
        tag, children: [], setAttribute(key, value) { this[key] = value; },
        append(child) { this.children.push(child); },
    }) };
    const link = { textContent: 'Široki Brijeg' };
    const crests = [];
    const row = { dataset: { status: 'zakazano' }, querySelector: () => ({ dataset: { match: '17' } }) };
    const team = {
        dataset: { crest: '/club.png' }, lastElementChild: link,
        closest: () => row, prepend: node => crests.push(node),
    };
    const league = { querySelectorAll: selector => selector === '[data-crest]' && 'crest' in team.dataset ? [team] : [] };
    scoreDays.expand(league, 'uzivo', new Set());
    scoreDays.expand(league, 'favoriti', new Set([18]));
    assert.equal(crests.length, 0);
    scoreDays.expand(league, 'favoriti', new Set([17]));
    scoreDays.expand(league, 'sve', new Set());
    assert.equal(crests.length, 1);
    assert.equal(crests[0].children[0].textContent, 'Š');
    assert.equal(crests[0].children[1].src, '/club.png');
    assert.equal(team.lastElementChild, link);
});

function page(day, versions, markers = [], count = 10) {
    const groups = versions.map(sectionVersion => ({ dataset: { sectionVersion } }));
    const inert = { importNode: node => structuredClone(node) };
    const restored = [];
    return {
        restored,
        dataset: { boardDay: day, boardToken: 'token-' + day },
        ownerDocument: { createElement: () => ({ content: { ownerDocument: inert } }) },
        querySelector: () => markers[0] ?? null,
        querySelectorAll(selector) {
            if (selector === '.score-match') return { length: count };
            if (selector === '[data-section-version]') return groups;
            return markers.map(reuseSection => ({
                dataset: { reuseSection },
                replaceWith: node => restored.push(node.dataset.sectionVersion),
            }));
        },
    };
}

test('only matching sections return, with no shared state between boards', () => {
    const board = page('today', ['changed', 'same']);
    scoreDays.restore(board, page('tomorrow', []));
    assert.equal(scoreDays.token(board, 'today'), 'token-today');
    assert.equal(scoreDays.token(page('today', []), 'today'), null);
    board.dataset.boardDay = 'tomorrow';
    const next = page('today', ['new'], ['same']);
    assert.equal(scoreDays.restore(board, next), true);
    assert.deepEqual(next.restored, ['same']);
    assert.equal(scoreDays.token(board, 'today'), null);
    assert.equal(scoreDays.restore(board, page('missing', [], ['lost'])), false);
});

test('memory is bounded by two departed days and a row limit', () => {
    const board = page('one', ['a']);
    for (const day of ['one', 'two', 'three']) {
        board.dataset.boardDay = day;
        scoreDays.restore(board, page('next', []));
    }
    assert.equal(scoreDays.token(board, 'one'), null);
    assert.ok(scoreDays.token(board, 'two'));
    assert.ok(scoreDays.token(board, 'three'));
    const large = page('busy', ['a'], [], 2001);
    scoreDays.restore(large, page('next', []));
    assert.equal(scoreDays.token(large, 'busy'), null);
});
