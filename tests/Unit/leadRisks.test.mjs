import assert from 'node:assert/strict';
import test from 'node:test';
import { leadRisk } from '../../resources/js/composables/leadRisks.ts';
const task = {
    title: 'Follow up',
    start: 1,
    end: 30,
    owner: 1,
    result: 2,
    lead: 'follow-ups',
};
test('lead suggestions inherit responsibility and objective without modifying the task', () => {
    const follow = leadRisk(task, 30);
    assert.match(follow.title, /interested buyers/);
    assert.match(follow.response, /referrals/);
    assert.deepEqual([follow.owner, follow.result, follow.day], [1, 2, 3]);
    const post = leadRisk(
        { ...task, lead: 'product posts', owner: 2, result: 0 },
        30,
    );
    assert.match(post.response, /backup photo/);
    assert.deepEqual([post.owner, post.result, post.day], [2, 0, 1]);
    follow.owner = 3;
    assert.equal(task.owner, 1);
});
test('review days stay in the scheduled window and ordinary tasks stay manual', () => {
    assert.equal(leadRisk({ ...task, start: 8, end: 9 }, 10).day, 9);
    assert.equal(
        leadRisk({ ...task, start: 10, end: 10, lead: 'calls' }, 10).day,
        10,
    );
    assert.equal(leadRisk({ ...task, lead: undefined }, 30), null);
    assert.equal(leadRisk(task, 0), null);
    assert.equal(leadRisk({ ...task, end: 0 }, 30), null);
});
