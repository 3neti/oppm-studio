import assert from 'node:assert/strict';
import test from 'node:test';
import { rehearsalSchedule } from '../../resources/js/composables/rehearsal.ts';

test('rehearsal seeks to protocol boundaries and holds the decision at five minutes', () => {
    const times = [
        '0:00–0:30',
        '0:30–1:15',
        '1:15–1:40',
        '1:40–2:00',
        '2:00–3:00',
        '3:00–4:00',
        '4:00–5:00',
    ];
    const plan = rehearsalSchedule(times.map((time) => ({ time })));

    for (const [index, start] of [0, 30, 75, 100, 120, 180, 240].entries()) {
        assert.equal(plan.start(index), start);
        assert.equal(plan.at(start).index, index);

        if (index) {
assert.equal(plan.at(start - 0.01).index, index - 1);
}
    }

    assert.deepEqual(plan.at(305), { index: 6, remaining: 0, stepSeconds: 0 });
});
