import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { load } from 'js-yaml';
import {
    reviewRows,
    reviewedProposal,
} from '../../resources/js/composables/proposalReview.ts';
import {
    validateDemoSchedule,
    scheduleSlots,
    parseChanges,
    setSchedule,
    refinementPrompt,
} from '../../resources/js/composables/scheduleRefinement.ts';

const read = (file) =>
    readFileSync(new URL('../../' + file, import.meta.url), 'utf8');
const source = load(
    read('public/agents/examples/v1/briefs/flying-bicycle-proposal.yaml'),
).proposal;
const response = read('resources/oppm/flying-bicycle-month-24.json');
const example = JSON.parse(response);
test('preview is inert, apply changes dates only, undo restores the review', () => {
    const rows = reviewRows(source);

    for (const row of Object.values(rows).flat()) {
        row.decision = 'Accepted';
    }

    rows.initiatives[0].item.title = 'Keep this edit';
    const original = structuredClone(rows);
    const slots = scheduleSlots(rows);
    const changes = parseChanges(response, slots, 36);
    assert.deepEqual(rows, original);
    assert.equal(changes.length, 15);
    setSchedule(rows, changes);
    const p = reviewedProposal(source, rows);
    assert.equal(p.initiatives[13].start, 24);
    assert.equal(p.initiatives[0].title, 'Keep this edit');
    assert.equal(p.risks[3].review_day, 22);
    assert.equal(p.execution.checkpoints[4].period, 24);
    assert.deepEqual(p.dashboard, source.dashboard);
    assert.equal(source.initiatives[13].start, 35);
    assert.throws(() => parseChanges(response, scheduleSlots(rows), 36));
    setSchedule(rows, changes, true);
    assert.deepEqual(rows, original);
});
test('only current in-range schedule changes are allowed', () => {
    const rows = reviewRows(source);
    const slots = scheduleSlots(rows);
    const first = example[0];

    for (const changes of [
        [],
        [first, first],
        [{ ...first, after: [0, 8] }],
        [{ ...first, after: [9, 8] }],
        [{ ...first, after: [1, 37] }],
        [{ ...first, after: [1.5, 6] }],
        [{ ...first, after: [1] }],
        [{ ...first, title: 'Unapproved' }],
        [{ ...first, before: [1, 2] }],
        [{ ...first, label: 'stale' }],
        [{ ...first, after: first.before }],
        [{ ...example.find((c) => c.id === 'C4'), after: [6] }],
    ]) {
        assert.throws(() => parseChanges(JSON.stringify(changes), slots, 36));
    }

    rows.initiatives[13].decision = 'Rejected';
    rows.dashboard[0].decision = 'Rejected';
    const current = scheduleSlots(rows);
    assert.throws(() => parseChanges(response, current, 36));
    const prompt = refinementPrompt('Move to month 24', 36, current);
    assert(!prompt.includes('"T14"'));
    assert(!prompt.includes('"C5"'));
    assert(!prompt.includes('raci'));
});

test('moving the investor demonstration keeps checks and rehearsal ahead of it', () => {
    const slots = scheduleSlots(reviewRows(source));
    const changes = parseChanges(response, slots, 36);
    const request = 'Move the demo from Month 35 to Month 24.';
    validateDemoSchedule(slots, changes, request);

    for (const key of ['T12', 'T13', 'R4', 'C3', 'C4', 'C5']) {
        assert.throws(() =>
            validateDemoSchedule(
                slots,
                changes.filter((c) => c.id !== key),
                request,
            ),
        );
    }

    assert.throws(() =>
        validateDemoSchedule(slots, changes, 'Move to Month 22'),
    );
});
