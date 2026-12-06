import test from 'node:test';
import assert from 'node:assert/strict';
import { scoreDays } from '../../resources/js/score-days.js';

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
