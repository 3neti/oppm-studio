import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { load } from 'js-yaml';
import {
    reviewRows,
    reviewedProposal,
} from '../../resources/js/composables/proposalReview.ts';

const source = load(
    readFileSync(
        new URL(
            '../../public/agents/examples/v1/briefs/flying-bicycle-proposal.yaml',
            import.meta.url,
        ),
        'utf8',
    ),
).proposal;
test('modified, pending and rejected rows stay independent of the original research proposal', () => {
    const rows = reviewRows(source);
    rows.initiatives[0].item.title = 'Interview five investors';
    rows.initiatives[0].decision = 'Accepted';
    rows.initiatives[1].decision = 'Rejected';
    assert.equal(reviewedProposal(source, rows).initiatives.length, 1);
    assert.notEqual(
        source.initiatives[0].title,
        rows.initiatives[0].item.title,
    );
    assert.equal(
        reviewedProposal(source, rows).initiatives[0].title,
        'Interview five investors',
    );
});
test('removing linked items and renaming a measure reconciles the approved plan', () => {
    const rows = reviewRows(source);

    for (const row of Object.values(rows).flat()) {
        row.decision = 'Accepted';
    }

    rows.stakeholders[2].decision = 'Rejected';
    rows.key_results[1].decision = 'Rejected';
    rows.dashboard[1].decision = 'Rejected';
    rows.dashboard[2].item.label = 'Reviews';
    rows.notes[0].decision = 'Rejected';
    const result = reviewedProposal(source, rows);
    assert.equal(result.review, undefined);
    assert.equal(result.gate, source.gate);
    assert.deepEqual(result.initiatives[1].key_results, ['G1']);
    assert(!('EN' in result.initiatives[0].raci));
    assert(!('G2' in result.risks[1].objective_impact));
    assert(result.execution.leads.includes('Reviews'));
    assert(result.execution.checkpoints.some((c) => c.metric === 'Reviews'));
    assert(
        !result.execution.checkpoints.some((c) => c.metric === 'Interviews'),
    );
    assert.equal(source.execution.checkpoints.length, 5);
});
