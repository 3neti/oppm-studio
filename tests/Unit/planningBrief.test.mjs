import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import Ajv from 'ajv';
import { JSON_SCHEMA, load } from 'js-yaml';
import {
    briefYaml,
    housingGoal,
    prepareBrief,
    reviewedResearch,
    liveResearchRows,
    researchRange,
    researchRoster,
    researchPrompt,
    followUpPrompt,
    matchesResearchContext,
    nextFocus,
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
test('partial answers retain zero and remove resolved approval follow-up', () => {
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

test('capacity inputs are typed and discovery preserves unanswered fields', () => {
    const plan = prepareBrief(seed, {
        crews: '2',
        units_per_crew_month: '2',
        recovery: 'Review assumptions first',
    });
    assert.deepEqual(plan.constraints, { crews: 2, units_per_crew_month: 2 });
    assert(valid(parse(briefYaml(plan))));
    const open = prepareBrief(
        { goal: 'Launch a flying bicycle in 3 years' },
        { evidence: 'Concept only', research: 'Check independent sources' },
    );
    assert(valid(parse(briefYaml(open))));
    assert.equal(open.constraints, undefined);
});

test('agent report preserves source lists and leaves human decisions open', () => {
    const sample = parse(read('agents/examples/v1/briefs/flying-bicycle.yaml'));
    assert(valid(sample));
    const prompt = researchPrompt(sample.brief.goal);
    assert(prompt.includes(sample.brief.goal));
    assert(!prompt.includes(sample.brief.discovery.sources[0].url));
    const result = parse(
        briefYaml(prepareBrief(sample.brief, { completion: 'Prototype' })),
    );
    assert(valid(result));
    assert.deepEqual(result.brief.discovery, sample.brief.discovery);
    assert.equal(result.brief.outcome.completion, 'Prototype');
});

test('follow-up preserves confirmed answers and filters unrelated fields', () => {
    const first = parse(
        read('agents/examples/v1/briefs/flying-bicycle.yaml'),
    ).brief;
    const sample = parse(
        read('agents/examples/v1/briefs/flying-bicycle-investors.yaml'),
    );
    assert(valid(sample));
    const next = sample.brief;
    const saved = {
        ...first,
        outcome: next.outcome,
        project_leader: 'Private leader',
    };
    const prompt = followUpPrompt(saved);
    assert(prompt.includes(next.outcome.completion));
    assert(prompt.includes('discovery.tasks'));
    assert.equal(next.discovery.tasks.length, 7);
    assert(
        matchesResearchContext(
            { goal: next.goal, outcome: next.outcome },
            next,
        ),
    );
    assert.equal(
        prepareBrief(next, { completion: 'Commercial launch' }).discovery.tasks,
        undefined,
    );
    assert.deepEqual(
        parse(briefYaml(next)).brief.discovery.tasks,
        next.discovery.tasks,
    );
    const malformed = structuredClone(sample);
    malformed.brief.discovery.tasks[0].source = 0;
    assert(!valid(malformed));
    assert(prompt.includes(first.discovery.sources[0].url));
    assert(!prompt.includes('Private leader'));
    assert.equal(nextFocus(saved), 'evidence');
    assert(matchesResearchContext(saved, next));

    for (const change of [
        { outcome: { completion: 'First sale' } },
        { duration: { value: 2, unit: 'year' } },
        { evidence: 'Invented' },
        { discovery: first.discovery },
        { project_leader: 'Other' },
    ]) {
        assert(!matchesResearchContext(saved, { ...next, ...change }));
    }

    assert.equal(nextFocus({ ...next, evidence: 'Reviewed' }), 'research');
});

test('individual review keeps source evidence and requires both objectives before preview', () => {
    const { tasks } = parse(
        read('agents/examples/v1/briefs/flying-bicycle-investors.yaml'),
    ).brief.discovery;
    const baseline = structuredClone(tasks);
    const decisions = {
        0: { status: 'accepted' },
        1: { status: 'rejected' },
        2: {
            status: 'modified',
            task: {
                ...tasks[2],
                title: 'Review prototype feasibility',
                start_month: 4,
                end_month: 10,
                source: 2,
                rationale: 'discard me',
            },
        },
    };
    const review = () => reviewedResearch(tasks, decisions, 36);
    assert.equal(review().pending, 4);
    assert.equal(review().ready, false);

    for (const i of [3, 4, 5, 6]) {
        decisions[i] = { status: 'accepted' };
    }

    const result = review();
    assert.equal(result.ready, true);
    assert.deepEqual(
        [result.accepted, result.modified, result.rejected],
        [5, 1, 1],
    );
    assert.deepEqual(result.kept, [
        tasks[0],
        {
            ...tasks[2],
            title: 'Review prototype feasibility',
            start_month: 4,
            end_month: 10,
        },
        ...tasks.slice(3),
    ]);

    for (const bad of [
        { title: ' ' },
        { title: tasks[0].title },
        { start_month: 11 },
        { end_month: 37 },
        { start_month: 1.5 },
    ]) {
        const copy = {
            ...decisions,
            2: { status: 'modified', task: { ...decisions[2].task, ...bad } },
        };
        assert.equal(reviewedResearch(tasks, copy, 36).ready, false);
    }

    for (const i of [4, 5, 6]) {
        decisions[i] = { status: 'rejected' };
    }

    assert.equal(review().ready, false);
    assert.deepEqual(tasks, baseline);
});

test('live research grid reflects edits, cancellation, rejection and reset without changing the source', () => {
    const { tasks } = parse(
        read('agents/examples/v1/briefs/flying-bicycle-investors.yaml'),
    ).brief.discovery;
    const source = structuredClone(tasks);
    const decisions = { 0: { status: 'accepted' }, 1: { status: 'rejected' } };
    const task = {
        ...tasks[2],
        title: 'Updated review',
        owners: {
            R: 'Marco Reyes',
            A: 'Lina Cruz',
            C: 'Ana Lim',
            I: 'Sam Lee',
        },
        objective: 'outcome',
        start_month: 4,
        end_month: 10,
    };
    const rows = liveResearchRows(tasks, decisions, 36, { index: 2, task });
    assert.equal(rows[0].status, 'accepted');
    assert.deepEqual(rows[1].periods, []);
    assert.equal(rows[2].status, 'editing');
    assert.equal(rows[2].title, task.title);
    assert.equal(rows[2].objective, 'outcome');
    assert.deepEqual(rows[2].periods, [4, 5, 6, 7, 8, 9, 10]);
    const invalid = liveResearchRows(tasks, decisions, 36, {
        index: 2,
        task: { ...task, end_month: 37 },
    });
    assert.equal(invalid[2].valid, false);
    assert.deepEqual(invalid[2].periods, [7, 8, 9, 10, 11, 12]);
    const reset = liveResearchRows(tasks, {}, 36);
    assert.equal(reset[1].status, 'undecided');
    assert.equal(reset[2].title, tasks[2].title);
    const saved = liveResearchRows(
        tasks,
        { ...decisions, 2: { status: 'modified', task } },
        36,
    );
    assert.equal(saved[2].status, 'modified');
    assert.deepEqual(rows[2].owners, task.owners);
    assert.deepEqual(saved[2].owners, task.owners);
    assert.deepEqual(
        reviewedResearch(
            tasks,
            { ...decisions, 2: { status: 'modified', task } },
            36,
        ).kept[1].owners,
        task.owners,
    );
    assert.deepEqual(saved[2].periods, rows[2].periods);
    assert.deepEqual(tasks, source);
});

test('sheet dragging resizes, moves and redraws bounded inclusive schedules', () => {
    for (const [from, to, anchor, month, start, end] of [
        [7, 12, 7, 4, 4, 12],
        [4, 12, 12, 10, 4, 10],
        [4, 10, 7, 9, 6, 12],
        [6, 12, 9, 7, 4, 10],
        [4, 10, 6, 1, 1, 7],
        [4, 10, 6, 36, 30, 36],
        [5, 5, 5, 19, 19, 19],
        [4, 10, 4, 16, 10, 10],
        [4, 10, 10, 1, 4, 4],
        [4, 10, 24, 12, 12, 24],
        [4, 10, 20, 40, 20, 36],
    ]) {
        assert.deepEqual(researchRange(from, to, anchor, month, 36), {
            start_month: start,
            end_month: end,
        });
    }
});

test('project team keeps leader first and reuses names across roles without mixing projects', () => {
    assert.deepEqual(
        researchRoster('Lina Cruz', [
            { owners: { R: ' Marco Reyes ', A: 'lina cruz', I: '' } },
            { owners: { C: 'marco reyes', R: 'Ana Lim' } },
        ]),
        ['Lina Cruz', 'Marco Reyes', 'Ana Lim'],
    );
    assert.deepEqual(researchRoster('Sam Lee', []), ['Sam Lee']);
});

test('defined team members can be selected before assigning any tasks', () => {
    const team = [
        { name: 'Lina Cruz', code: 'LC', role: 'Project Leader' },
        { name: 'Ana Lim', code: 'AML', role: 'Test Lead' },
    ];
    assert.deepEqual(researchRoster('Lina Cruz', [], team), [
        'Lina Cruz',
        'Ana Lim',
    ]);
    assert.deepEqual(
        researchRoster(
            'Lina Cruz',
            [{ owners: { R: 'ana lim', C: 'Sam Lee' } }],
            team,
        ),
        ['Lina Cruz', 'Ana Lim', 'Sam Lee'],
    );
});

test('a follow-up answer retains the interpreted budget, progress and deadline', () => {
    const facts = {
        goal: 'Build 100 houses by December 2028',
        deadline: '2028-12',
        outcome: { measure: 'housing units', target: 100, baseline: 20 },
        constraints: { budget: { amount: 150000000, currency: 'PHP' } },
    };
    const result = parse(
        briefYaml(prepareBrief(facts, { completion: 'Signed handover' })),
    );
    assert(valid(result));
    assert.deepEqual(result.brief, {
        ...facts,
        outcome: { ...facts.outcome, completion: 'Signed handover' },
    });
});
