import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { load } from 'js-yaml';
const read = (file) =>
    readFileSync(new URL('../../' + file, import.meta.url), 'utf8');
const source = load(
    read('public/agents/examples/v1/briefs/flying-bicycle-proposal.yaml'),
).proposal;
const response = read('resources/oppm/flying-bicycle-month-24.json');
const example = JSON.parse(response);
import { proposalImpact } from '../../resources/js/composables/proposalImpact.ts';
import {
    reviewRows,
    reviewedProposal,
} from '../../resources/js/composables/proposalReview.ts';
import {
    scheduleSlots,
    parseChanges,
} from '../../resources/js/composables/scheduleRefinement.ts';

test('Month 24 shows compressed work, overlapping design capacity and no clearance buffer without changing dates', () => {
    const rows = reviewRows(source);
    const copy = structuredClone(rows);
    const result = proposalImpact(rows, scheduleSlots(rows), example, true);
    assert.deepEqual(rows, copy);
    assert.deepEqual(
        result.compressed.map((t) => t.rate),
        [1.5, 1.5, 1.5, 1.5, 2, 2, 2],
    );
    const design = result.resources.find((r) => r.code === 'EN');
    assert.equal(design.prior.load, 2);
    assert.deepEqual(design.next, {
        month: 13,
        end: 14,
        ids: 'T7 + T8',
        load: 3,
    });
    assert.equal(result.last, 25);
    assert.match(result.warnings.join(' '), /M18.*M25/);
});
test('accounts for rejected tasks, changed assignments and project-specific dependencies', () => {
    const rows = reviewRows(source);
    rows.initiatives[7].decision = 'Rejected';
    rows.initiatives[6].item.raci = { PL: 'A' };
    const slots = scheduleSlots(rows);
    const result = proposalImpact(rows, slots, example, false);
    assert.equal(result.compressed.length, 6);
    assert.equal(
        result.resources.some((r) => r.code === 'PL'),
        false,
    );
    assert.deepEqual(result.warnings, [
        'T7 has no responsible role. Assign one before estimating capacity.',
    ]);
    const conflict = example.map((c) =>
        c.id === 'T10' ? { ...c, after: [18, 20] } : c,
    );
    assert.match(
        proposalImpact(rows, slots, conflict, true).warnings.join(' '),
        /Possible conflict/,
    );
});

import {
    designTradeoffs,
    optionB,
} from '../../resources/js/composables/designTradeoffs.ts';
test('flat-budget split preserves each task effort within two engineers', () => {
    const rows = reviewRows(source);
    const slots = scheduleSlots(rows);
    const model = designTradeoffs(rows, slots, example, 2);
    assert.deepEqual(
        [model.even, model.leveled, model.original, model.prior],
        [3, 2, 2, 35],
    );
    assert.deepEqual([model.effort, model.available], [15, 16]);
    for (const [key, total] of [
        ['dev', 9],
        ['docs', 6],
    ]) {
        assert.equal(
            model.phases.reduce(
                (sum, p) => sum + (p.months[1] - p.months[0] + 1) * p[key],
                0,
            ),
            total,
        );
    }
    assert.equal(model.phases[1].docs, 1);
    assert.equal(model.phases[1].dev, 1);
    assert.ok(designTradeoffs(rows, slots, example, 1).leveled > 1);
    assert.equal(designTradeoffs(rows, slots, [], 2), null);
    rows.initiatives[6].item.raci.EN = 'C';
    assert.equal(designTradeoffs(rows, slots, example, 2), null);
});

test('Option B carries two engineers and pending controls into the reviewed proposal without mutating the source', () => {
    const rows = reviewRows(source);
    const slots = scheduleSlots(rows);
    const changes = parseChanges(response, slots, 36);
    const draft = optionB(rows, slots, changes, 2, example);
    assert.equal(rows.initiatives[13].item.start, 35);
    assert.equal(rows.risks.length, 4);
    assert.equal(draft.initiatives[13].item.start, 24);
    assert.equal(draft.notes[0].decision, 'Pending');
    for (const row of Object.values(draft).flat()) row.decision = 'Accepted';
    const plan = reviewedProposal(source, draft);
    assert.deepEqual(
        plan.initiatives.slice(6, 8).map((t) => t.tor_references[0]),
        [
            'M9–12 · 1.75 FTE / M13–14 · 1 FTE',
            'M13–14 · 1 FTE / M15–16 · 2 FTE',
        ],
    );
    assert.deepEqual(
        plan.risks.map((r) => r.review_day),
        [4, 6, 18, 22, 8, 20],
    );
    assert.ok(
        plan.risks.every(
            (r) =>
                r.status === 'pending' &&
                r.raci.PL === 'A' &&
                Object.values(r.raci).includes('R'),
        ),
    );
    assert.equal(
        optionB(draft, scheduleSlots(draft), changes, 2, example),
        null,
    );
    assert.equal(optionB(rows, slots, changes, 1, example), null);
    rows.risks[1].item.target_or_threshold = 'Keep my change';
    assert.equal(optionB(rows, slots, changes, 2, example), null);
});
