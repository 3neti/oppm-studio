import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import Ajv from 'ajv';
import { JSON_SCHEMA, load } from 'js-yaml';
import {
    briefYaml,
    housingGoal,
    housingQuestions,
    prepareBrief,
} from '../../resources/js/composables/planningBrief.ts';

const read = (path) =>
    readFileSync(new URL('../../public/' + path, import.meta.url), 'utf8');
const valid = new Ajv({ format: 'full' }).compile(
    JSON.parse(read('schemas/v1/brief.schema.json')),
);
const parse = (source) => load(source, { schema: JSON_SCHEMA });
const fixture = (name) =>
    parse(read('agents/examples/v1/briefs/housing-' + name + '.yaml'));
const { goal } = fixture('goal').brief;
const seed = housingGoal(goal);

test('the sentence gives a target and duration without inventing a baseline or start', () => {
    assert(valid(fixture('goal')));
    assert.deepEqual(seed, {
        goal,
        outcome: { measure: 'housing units', target: 100 },
        duration: { value: 18, unit: 'month' },
    });
    assert.deepEqual(parse(briefYaml(prepareBrief(seed, {}))), { brief: seed });
    assert.equal(housingQuestions({}).length, 10);
    assert.deepEqual(housingGoal('Build 100 homes in a year').duration, {
        value: 1,
        unit: 'year',
    });
    assert.equal(
        housingGoal('Build 100 housing units in 90 days').duration.value,
        90,
    );
    assert.equal(housingGoal('I want to sell 100 shirts in 30 days'), null);
});
test('partial answers retain zero and prompt for missing approvals', () => {
    const sample = fixture('partial');
    assert(valid(sample));
    const {
        constraints,
        outcome,
        start_date,
        project_leader,
        checkpoint,
        risk_response,
    } = sample.brief;
    const answers = {
        ...constraints,
        completion: outcome.completion,
        baseline: '0',
        start_date,
        project_leader,
        checkpoint,
        risk_response,
    };
    assert.deepEqual(parse(briefYaml(prepareBrief(seed, answers))), sample);
    assert.deepEqual(
        housingQuestions(answers)
            .filter((q) => !answers[q.key])
            .map((q) => q.key),
        ['funding'],
    );
    assert.match(housingQuestions(answers)[1].prompt, /signed handover/);

    for (const approvals of ['pending', 'partial', 'ready']) {
        assert.equal(
            housingQuestions({ approvals }).some(
                (q) => q.key === 'approval_plan',
            ),
            approvals !== 'ready',
        );
    }

    assert.equal(
        prepareBrief(seed, { ...answers, approvals: 'ready' }).constraints
            .approval_plan,
        undefined,
    );
});
test('reject invalid answers and finished plan envelopes', () => {
    for (const brief of [
        {},
        { goal: ' ' },
        { goal, unknown: true },
        { goal, start_date: '2027-02-29' },
        { goal, outcome: { baseline: -1 } },
        { goal, duration: { value: 0, unit: 'month' } },
        { goal, constraints: { approvals: 'maybe' } },
    ]) {
        assert(!valid({ brief }));
    }

    assert(!valid({ oppm: seed }));
});
