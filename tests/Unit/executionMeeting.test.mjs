import test from 'node:test';
import assert from 'node:assert/strict';
import {
    meetingPriorities,
    meetingDraft,
} from '../../resources/js/composables/executionMeeting.ts';

test('only unresolved exceptions become meeting priorities', () => {
    const items = [
        'Recovered',
        'Intervention',
        'Met',
        'Missing evidence',
        'Overdue checkpoint',
        'Forecast risk',
    ].map((kind) => ({ kind, label: 'Kits' }));
    assert.deepEqual(
        meetingPriorities(items).map((item) => item.kind),
        [
            'Intervention',
            'Missing evidence',
            'Overdue checkpoint',
            'Forecast risk',
        ],
    );
    assert.match(meetingDraft(items[3]).action, /dated reading/);
    assert.equal(meetingDraft(items[1]).owner, '');
});
test('day-specific store proposals stay tied to the chosen measure', () => {
    assert.equal(meetingDraft({ label: 'Same-day replies' }, 14).owner, 'Ben');
    assert.equal(meetingDraft({ label: 'Paid orders' }, 14).owner, '');
    assert.equal(meetingDraft({ label: 'Paid orders' }, 21).owner, 'Ana');
});
test('a meeting without exceptions can review an open board action', () => {
    const action = { owner: 'Engineering', action: 'Submit reports' };
    assert.deepEqual(meetingDraft(undefined, undefined, action), action);
    assert.deepEqual(meetingDraft(), { owner: '', action: '' });
});
