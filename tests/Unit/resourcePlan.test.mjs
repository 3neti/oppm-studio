import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import Ajv from 'ajv';
import { load, loadAll } from 'js-yaml';
import {
    resourceBriefing,
    resourceMarks,
} from '../../resources/js/composables/resourceBriefing.ts';
import {
    recoveryException,
    escalateRecovery,
    previewResourceProposal,
    compareRecoveries,
    alternativesPrompt,
    resourcePrompt,
    packResources,
    unpackResources,
    validateHistory,
    capacityForecast,
    approveResourcePlan,
    saveResourceReport,
    resourceStatus,
    resourcePlanAt,
    revisedBudget,
} from '../../resources/js/composables/resourcePlan.ts';

const schema = (name) =>
    new Ajv({
        schemas:
            name === 'alternatives'
                ? [
                      JSON.parse(
                          readFileSync(
                              new URL(
                                  '../../public/schemas/v1/recovery.schema.json',
                                  import.meta.url,
                              ),
                              'utf8',
                          ),
                      ),
                  ]
                : [],
    }).compile(
        JSON.parse(
            readFileSync(
                new URL(
                    '../../public/schemas/v1/' + name + '.schema.json',
                    import.meta.url,
                ),
                'utf8',
            ),
        ),
    );
const resources = schema('resources');
const recovery = schema('recovery');
const alternatives = schema('alternatives');
const examples = [
    [
        'housing-18-months',
        'crew-days',
        12,
        12,
        [
            [3, 96, 60, 40, 4, 72, 24],
            [4, 40, 12, 24, 0, 12, 24],
        ],
    ],
    [
        'shirts',
        'sales hours',
        2,
        14,
        [
            [1, 46, 21, 27, 2, 23, 23],
            [2, 14, 5, 7, 0, 5, 7],
        ],
    ],
    [
        'web-app',
        'developer-weeks',
        4,
        3,
        [
            [3, 6, 4, 2, 0, 6, 0],
            [4, 8, 4, 4, 2, 6, 0],
        ],
    ],
];

for (const [file, unit, capacity, period, data] of examples) {
    test(file + ' uses its own task windows and owners for recovery', () => {
        const source = load(
            readFileSync(
                new URL(
                    '../../public/agents/examples/v1/' + file + '.yaml',
                    import.meta.url,
                ),
                'utf8',
            ),
        ).oppm;
        const deadline = source.timeline.periods;
        const plan = {
            unit,
            capacity,
            deadline,
            tasks: data.map(([id, budget]) => {
                const t = source.initiatives[id - 1];

                return {
                    index: id - 1,
                    title: t.title,
                    start: t.start,
                    end: t.end,
                    budget,
                    owner: Object.keys(t.raci).find((k) => t.raci[k] === 'A'),
                };
            }),
        };
        const first = {
            period,
            work: data.map((t) => ({ actual: t[2], remaining: t[3] })),
        };
        const state = saveResourceReport({ plan, reports: [] }, first);
        assert.equal(resourceStatus(state).current.forecast, deadline + 1);
        const project = source.header.project;
        const sample = (kind) =>
            readFileSync(
                new URL(
                    '../../public/agents/examples/v1/recovery/' +
                        file +
                        '-' +
                        kind +
                        '.yaml',
                    import.meta.url,
                ),
                'utf8',
            );
        const input = load(sample('resources'));
        assert.deepEqual(input, {
            studio_resources: { project, history: state },
        });
        assert.ok(
            resourcePrompt(project, state).includes(JSON.stringify(input)),
        );
        const batch = sample('alternatives');
        assert.ok(
            alternatives(load(batch)),
            JSON.stringify(alternatives.errors),
        );
        assert.ok(
            alternativesPrompt(project, state).includes(JSON.stringify(input)),
        );
        const comparison = compareRecoveries(batch, project, state);
        assert.deepEqual(
            comparison.options.map((o) => o.result.forecast),
            [deadline + 1, deadline, deadline],
        );
        assert.deepEqual(
            comparison.options.map((o) => o.eligible),
            [false, true, false],
        );
        assert.equal(comparison.options[2].result.over, 0);

        for (const change of [
            (o) => o.pop() && o.pop(),
            (o) => (o[1].name = o[0].name),
            (o) => (o[1].cost = -2),
            (o) => o[0].recovery_proposal.actions[0].actual++,
            (o) => (o[2].risk = 'Sure'),
            (o) => (o[0].extraCapacity = -1),
        ]) {
            const bad = JSON.parse(batch);
            change(bad.options);
            assert.throws(() =>
                compareRecoveries(JSON.stringify(bad), project, state),
            );
        }

        const uncertain = JSON.parse(batch);
        uncertain.options[1].cost = null;
        assert.equal(
            compareRecoveries(JSON.stringify(uncertain), project, state)
                .options[1].eligible,
            false,
        );
        const {
            name,
            cost,
            staffing,
            extraCapacity,
            risk,
            reason,
            proposal: paid,
        } = comparison.options[2];
        const funding = {
            name,
            cost,
            staffing,
            extraCapacity,
            risk,
            reason,
            option: 'C',
            currency: 'USD',
            startingBudget: 1000,
            responsible: plan.tasks[0].owner,
            accountable: 'PL',
        };
        const decision = {
            period,
            savings: paid.savings,
            basis: paid.verification,
            funding,
        };
        const funded = approveResourcePlan(state, decision);
        assert.equal(revisedBudget(funding), 1000 + cost);
        assert.equal(resourcePlanAt(funded, period).capacity, capacity);
        assert.equal(resourceStatus(funded).capacity, capacity + extraCapacity);
        assert.equal(resourceStatus(funded).baseline.forecast, deadline + 1);
        assert.equal(resourceStatus(funded).current.forecast, deadline);
        assert.throws(() => approveResourcePlan(funded, decision));
        assert.throws(() => saveResourceReport(funded, first));

        for (const patch of [
            { cost: -1 },
            { extraCapacity: 0 },
            { startingBudget: -10 },
            { responsible: '' },
            { accountable: '' },
            { currency: 'bad' },
        ]) {
            assert.throws(() =>
                validateHistory({
                    ...funded,
                    approval: {
                        ...decision,
                        funding: { ...funding, ...patch },
                    },
                }),
            );
        }

        const future = {
            period: period + 1,
            work: first.work.map((w, i) => ({
                ...w,
                actual: w.actual + (i ? 0 : capacity + extraCapacity),
            })),
        };
        assert.throws(() => saveResourceReport(state, future));
        const reported = saveResourceReport(funded, future);
        assert.equal(resourceStatus(reported).pending, false);
        assert.equal(
            resourceStatus(reported).status,
            'Funding actuals missing',
        );
        const [entries, extraWorked, spent, forecast] = {
            'housing-18-months': [
                [
                    [74, 26],
                    [12, 24],
                ],
                2,
                400,
                18,
            ],
            shirts: [
                [
                    [23, 25],
                    [6, 6],
                ],
                1,
                15,
                30,
            ],
            'web-app': [
                [
                    [6, 0],
                    [7, 1],
                ],
                1,
                1500,
                7,
            ],
        }[file];
        const follow = {
            period: period + 1,
            work: entries.map(([actual, remaining]) => ({ actual, remaining })),
            execution: { spent, extraWorked },
        };
        const tracked = saveResourceReport(funded, follow);
        const check = resourceStatus(tracked);
        assert.equal(check.current.forecast, forecast);
        assert.equal(check.execution.onSchedule, forecast === deadline);
        assert.equal(check.execution.balance, cost - spent);
        assert.equal(check.execution.worked, capacity + extraWorked);
        assert.equal(check.execution.planned, capacity + extraCapacity);
        assert.equal(
            check.status,
            forecast === deadline
                ? 'Schedule recovered'
                : 'Intervention needed',
        );
        const issue = recoveryException(tracked);
        assert.equal(recoveryException(funded), null);

        if (file === 'web-app') {
            assert.deepEqual(issue.gaps, [
                'T4 used 3 of 4 planned developer-weeks.',
            ]);
            assert.equal(issue.unused, 1);
            assert.equal(issue.due, 5);
            assert.match(issue.action, /T4 .*1/);
            const request = {
                period: 4,
                due: 5,
                action: issue.action,
                responsible: funding.responsible,
                accountable: funding.accountable,
            };

            for (const patch of [
                { period: 3 },
                { due: 7 },
                { due: 3 },
                { accountable: 'QA' },
                { responsible: 'QA' },
                { action: ' ' },
            ]) {
                assert.throws(() =>
                    escalateRecovery(tracked, { ...request, ...patch }),
                );
            }

            const escalated = escalateRecovery(tracked, request);
            assert.equal(resourceStatus(escalated).current.forecast, 7);
            assert.throws(() => saveResourceReport(escalated, follow));
            assert.throws(() => escalateRecovery(escalated, request));
            const yaml = packResources('oppm: {}', {
                project,
                history: escalated,
            });
            assert.ok(resources(loadAll(yaml)[1]));
            assert.deepEqual(unpackResources(yaml).bundle.history, escalated);
            const briefing = resourceBriefing(
                {
                    stops: Array.from({ length: 7 }, () => ({
                        script: 'summary',
                        regions: [],
                    })),
                },
                escalated,
                resourceStatus(escalated),
                null,
            );
            assert.match(briefing.guide.stops[6].headline, /PL to review.*P5/);
            assert.ok(briefing.guide.stops[6].script.includes(request.action));
            assert.ok(
                !JSON.stringify(briefing.audience).includes(request.action),
            );
            const next = saveResourceReport(escalated, {
                ...follow,
                period: 5,
            });
            assert.deepEqual(validateHistory(next).escalation, request);
        } else {
            assert.equal(issue, null);
        }

        assert.throws(() => saveResourceReport(state, follow));

        for (const invalid of [
            { spent: -1 },
            { spent: 1.234 },
            { extraWorked: 0 },
            { extraWorked: extraCapacity + 1 },
        ]) {
            assert.throws(() =>
                saveResourceReport(funded, {
                    ...follow,
                    execution: { ...follow.execution, ...invalid },
                }),
            );
        }

        const later = { ...follow, period: period + 2 };

        for (const invalid of [{ spent: spent - 1 }, { extraWorked: 0 }]) {
            assert.throws(() =>
                saveResourceReport(tracked, {
                    ...later,
                    execution: { ...follow.execution, ...invalid },
                }),
            );
        }

        const excess = saveResourceReport(tracked, {
            ...later,
            execution: { extraWorked, spent: cost + 1 },
        });
        assert.equal(resourceStatus(excess).execution.balance, -1);
        assert.equal(
            resourceStatus(excess).status,
            'Recovery spending over budget',
        );
        const exported = packResources('oppm: {}', {
            project,
            history: tracked,
        });
        assert.ok(
            resources(loadAll(exported)[1]),
            JSON.stringify(resources.errors),
        );
        assert.deepEqual(unpackResources(exported).bundle.history, tracked);
        const raw = sample('proposal');
        assert.ok(recovery(load(raw)));
        const preview = previewResourceProposal(raw, project, state);
        assert.equal(preview.trial.forecast, deadline);
        assert.equal(preview.trial.feasible, true);
        assert.deepEqual(
            preview.savings,
            data.map((t) => t[4]),
        );
        assert.deepEqual(state, input.studio_resources.history);

        for (const mutate of [
            (r) => r.period++,
            (r) => (r.project += '!'),
            (r) => r.capacity++,
            (r) => r.actions.reverse(),
            (r) => r.actions[0].actual++,
            (r) => (r.actions[0].owner = '?'),
            (r) => (r.actions[0].saving = -1),
            (r) => (r.actions[0].saving = 999),
            (r) => (r.approved = true),
            (r) => (r.actions[0].action = ''),
            (r) => (r.verification = ' '),
        ]) {
            const bad = JSON.parse(raw);
            mutate(bad.recovery_proposal);
            assert.throws(() =>
                previewResourceProposal(JSON.stringify(bad), project, state),
            );
        }

        const noSavings = JSON.parse(raw);
        noSavings.recovery_proposal.actions.forEach((a) => (a.saving = 0));
        assert.equal(
            previewResourceProposal(JSON.stringify(noSavings), project, state)
                .trial.feasible,
            false,
        );
        const proposal = {
            period,
            savings: data.map((t) => t[4]),
            basis: 'Private verification',
        };
        assert.throws(() =>
            approveResourcePlan(state, { ...proposal, savings: [0, 0] }),
        );
        const approved = approveResourcePlan(state, proposal);
        assert.throws(() => previewResourceProposal(raw, project, approved));
        assert.ok(resourceStatus(approved).pending);
        assert.throws(() => saveResourceReport(approved, first));
        const next = saveResourceReport(approved, {
            period: period + 1,
            work: data.map((t) => ({ actual: t[5], remaining: t[6] })),
        });
        const status = resourceStatus(next);
        const base = readFileSync(
            new URL(
                '../../public/agents/examples/v1/' + file + '.yaml',
                import.meta.url,
            ),
            'utf8',
        );

        for (const history of [{ plan, reports: [] }, state, approved, next]) {
            const bundle = { project: source.header.project, history };
            const fileText = packResources(base, bundle);
            const docs = loadAll(fileText);
            assert.equal(docs.length, 2);
            assert.ok(resources(docs[1]), JSON.stringify(resources.errors));
            assert.deepEqual(docs[1].studio_resources, bundle);
            const restored = unpackResources(fileText.replaceAll('\n', '\r\n'));
            assert.deepEqual(load(restored.yaml), load(base));
            assert.deepEqual(restored.bundle, bundle);
            assert.deepEqual(
                resourceStatus(restored.bundle.history),
                resourceStatus(history),
            );
        }

        assert.equal(unpackResources(base).bundle, null);

        for (const corrupt of [
            (h) => h.reports.reverse(),
            (h) => h.reports.push(h.reports[1]),
            (h) => (h.reports[1].work[0].actual = -1),
            (h) => (h.plan.tasks[0].index = h.plan.tasks[1].index),
            (h) => (h.approval.savings = [0, 0]),
            (h) => (h.approval.period = 1),
            (h) => h.reports[0].work.pop(),
            (h) => (h.approval.basis = ''),
            (h) => (h.unexpected = true),
        ]) {
            const invalid = structuredClone(next);
            corrupt(invalid);
            assert.throws(() => validateHistory(invalid));
        }

        assert.throws(() =>
            unpackResources(base + '\n--- # studio-resources-v1\n{}'),
        );

        assert.equal(status.current.forecast, deadline);
        assert.equal(
            status.saved,
            proposal.savings.reduce((a, b) => a + b),
        );
        assert.ok(status.comparison.every((r) => r.variance === 0));
        assert.ok(
            status.trial.allocation.every(
                (p) => p.amounts.reduce((a, b) => a + b) <= capacity,
            ),
        );
        assert.equal(resourceMarks(next, status, 4).length, 0);
        assert.ok(resourceMarks(next, status, 2)[1].text.includes(unit));
        const brief = resourceBriefing(
            {
                stops: Array.from({ length: 7 }, () => ({
                    script: 'summary',
                    regions: [],
                })),
            },
            next,
            status,
            null,
        );
        assert.ok(brief.audience[1].includes('P' + deadline));
        assert.ok(!JSON.stringify(brief.audience).includes(proposal.basis));
        assert.equal(brief.guide.stops[3].cue, proposal.basis);
    });
}

test('does not borrow capacity from before a task release or after its deadline', () => {
    const plan = {
        unit: 'hours',
        capacity: 2,
        deadline: 8,
        tasks: [{ index: 1, start: 4, end: 4, budget: 3, owner: 'A' }],
    };
    const report = { period: 3, work: [{ actual: 0, remaining: 3 }] };
    assert.equal(capacityForecast(plan, report).forecast, 9);
    assert.throws(() =>
        saveResourceReport(
            { plan, reports: [] },
            { period: 4, work: [{ actual: 3, remaining: 0 }] },
        ),
    );
    assert.throws(() => capacityForecast(plan, report, [4]));
    assert.throws(() =>
        capacityForecast(plan, {
            period: 3,
            work: [{ actual: 1, remaining: 2 }],
        }),
    );
});
