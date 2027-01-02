import assert from 'node:assert/strict';
import test from 'node:test';
import {
    planActivity,
    activityTitle,
} from '../../resources/js/composables/leadTasks.ts';
const follow = { label: 'Follow-ups', daily: 5 };
const post = { label: 'Product posts', daily: 1 };
const blank = { title: '', start: 1, end: 1, result: 0, owner: 0 };
test('daily commitments use the blank task once, with independent owners and objectives', () => {
    const tasks = [{ ...blank }],
        people = [];
    assert.equal(planActivity(tasks, people, 'Ana', follow, 30, 'Ben', 0), '');
    assert.equal(planActivity(tasks, people, 'Ana', post, 30, 'Cara', 1), '');
    assert.deepEqual(people, ['Ben', 'Cara']);
    assert.deepEqual(
        tasks.map((t) => [t.title, t.start, t.end, t.owner, t.result]),
        [
            ['Follow up with 5 interested buyers daily', 1, 30, 1, 0],
            ['Publish 1 product post daily', 1, 30, 2, 1],
        ],
    );
    assert.ok(planActivity(tasks, people, 'Ana', follow, 30, 'Dan', 1));
    assert.equal(tasks.length, 2);
    assert.equal(people.length, 2);
});
test('preserves manual rows and reuses existing owners', () => {
    const tasks = [{ ...blank, title: 'Prepare store' }],
        people = ['Ben'];
    planActivity(tasks, people, 'Ana', follow, 15, ' ben ', 0);
    planActivity(tasks, people, 'Ana', post, 15, '', 0);
    assert.deepEqual(
        tasks.map((t) => t.owner),
        [0, 1, 0],
    );
    assert.equal(tasks[0].title, 'Prepare store');
    assert.equal(
        activityTitle({ label: 'Calls', daily: 2 }),
        'Calls · 2 per day',
    );
});
test('rejects capacity overflow without adding tasks or people', () => {
    const tasks = [],
        people = Array(7).fill('Member');
    assert.ok(planActivity(tasks, people, 'Ana', post, 30, 'Cara', 0));
    assert.equal(tasks.length, 0);
    const full = Array(22).fill({ ...blank, title: 'Manual' });
    assert.ok(planActivity(full, people, 'Ana', post, 30, '', 0));
    assert.equal(full.length, 22);
});
