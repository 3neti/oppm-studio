import assert from 'node:assert/strict';
import test from 'node:test';
import {
    boardFollowUp,
    decisionRegister,
} from '../../resources/js/composables/decisionRegister.ts';

test('register reconstructs status and history as of the selected day', () => {
    const items = [
        {
            id: 'a',
            date: '2026-12-21',
            due: '2026-12-27',
            closedOn: '2027-01-04',
        },
        { id: 'b', date: '2026-12-28', due: '2027-01-04', closedOn: null },
    ];
    const reviews = [
        { date: '2026-12-28', decisionResults: { a: 'Carry forward' } },
        { date: '2027-01-04', decisionResults: { a: 'Done' } },
    ];
    const at = (date) => decisionRegister(items, reviews, date);
    assert.deepEqual(
        at('2026-12-27').map((row) => row.status),
        ['Outstanding'],
    );
    assert.deepEqual(
        at('2026-12-28').map((row) => row.status),
        ['Overdue', 'Outstanding'],
    );
    assert.equal(at('2026-12-28')[0].history.length, 1);
    const [b, a] = at('2027-01-04');
    assert.deepEqual(b.history, []);
    assert.equal(a.status, 'Completed');
    assert.deepEqual(
        a.history.map((event) => event.result),
        ['Carry forward', 'Done'],
    );
});
test('briefing prioritizes recovery and distinguishes closed actions', () => {
    const items = [
        { date: '2026-12-21', owner: 'QA', due: '2027-01-04', closedOn: null },
        {
            date: '2026-12-21',
            owner: 'Engineering',
            due: '2026-12-28',
            closedOn: null,
        },
        {
            date: '2026-12-21',
            owner: 'QA',
            due: '2026-12-27',
            closedOn: '2026-12-28',
        },
    ];
    const summary = boardFollowUp(items, [], '2027-01-01');
    assert.equal(summary.counts, '1 overdue · 1 outstanding · 1 completed');
    assert.match(summary.prompt, /Engineering/);
    assert.equal(boardFollowUp(items, [], '2026-12-20'), null);
    assert.equal(
        boardFollowUp(items.slice(2), [], '2027-01-01').prompt,
        'All prior actions are closed.',
    );
});
