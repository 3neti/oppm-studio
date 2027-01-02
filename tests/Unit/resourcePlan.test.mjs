import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { load, loadAll } from 'js-yaml';
import {
    packResources,
    unpackResources,
    validateHistory,
    capacityForecast,
    approveResourcePlan,
    saveResourceReport,
    resourceStatus,
} from '../../resources/js/composables/resourcePlan.ts';
import {
    resourceBriefing,
    resourceMarks,
} from '../../resources/js/composables/resourceBriefing.ts';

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
        const proposal = {
            period,
            savings: data.map((t) => t[4]),
            basis: 'Private verification',
        };
        assert.throws(() =>
            approveResourcePlan(state, { ...proposal, savings: [0, 0] }),
        );
        const approved = approveResourcePlan(state, proposal);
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
