import assert from 'node:assert/strict';
import test from 'node:test';
import { meetingAccountability } from '../../resources/js/composables/weeklyMeeting.ts';
const one = { owner: 'Ana', action: 'Check orders' };
const two = { owner: 'Ben', action: 'Cover afternoons' };
test('ties each outcome to its previous owner and separates new work from carryovers', () => {
    const summary = meetingAccountability(
        {
            results: ['Done', 'Carry forward'],
            commitments: [two, one],
            decisionResults: { a: 'Carry forward' },
            meeting: {
                actions: [
                    {
                        id: 'a',
                        owner: 'QA',
                        due: '2027-01-04',
                        action: 'Attach results',
                    },
                ],
            },
        },
        { commitments: [one, two] },
    );
    assert.deepEqual(summary.prior, [
        'Done · Ana · Check orders',
        'Carry forward · Ben · Cover afternoons',
    ]);
    assert.deepEqual(summary.next, [
        'Carried · Ben · Cover afternoons',
        'New · Ana · Check orders',
    ]);
    assert.deepEqual(summary.actions, [
        'Carry forward · QA · Due 2027-01-04 · Attach results',
    ]);
});
test('older reviews without metadata show only recorded board outcomes', () => {
    const summary = meetingAccountability({
        results: [],
        commitments: [],
        decisionResults: { b: 'Done' },
    });
    assert.deepEqual(summary.actions, [
        'Done · Board action details unavailable',
    ]);
    assert.deepEqual(summary.prior, []);
});
