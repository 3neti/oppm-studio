import type { WeeklyReview } from '../components/ExecutionReview.vue';
import type { ExceptionItem } from './executionExceptions';
import type { executionGuide } from './executionGuide';

type Plan = ReturnType<typeof executionGuide>['scoreboard'];
type History = Pick<WeeklyReview, 'date' | 'next' | 'scoreboard' | 'cutoff'>;
export type PaceInput = {
    label: string;
    current: number;
    target: number;
    day: number;
    deadline: number;
    unit: string;
    observed: number | null;
    basis: string;
    next?: string;
    window?: number;
    work?: boolean;
};

export function pace(input: PaceInput, extension = 0) {
    const { current, target, day, deadline, observed } = input;
    const remaining = Math.max(0, target - current);
    const time = Math.max(0, deadline - day) + extension;
    const needed = time > 0 ? remaining / time : null;
    const projected =
        !time || remaining === 0
            ? current
            : observed === null
              ? null
              : current + observed * time;
    const change =
        needed !== null &&
        observed !== null &&
        observed > 0 &&
        needed > observed
            ? (needed / observed - 1) * 100
            : null;
    const duration =
        remaining === 0
            ? 0
            : observed !== null && observed > 0
              ? Math.ceil(remaining / observed - 1e-10)
              : null;

    return { remaining, time, needed, projected, change, duration };
}

export function storePace(
    day: 1 | 14 | 21,
    orders: { current: number; target: number },
    deadline: number,
    prior: number,
): PaceInput {
    const gain = orders.current - prior;

    return {
        label: 'Paid orders',
        ...orders,
        day,
        deadline,
        unit: 'day',
        observed:
            day === 1
                ? null
                : day === 14
                  ? orders.current / day
                  : gain >= 0
                    ? gain / 7
                    : null,
        basis:
            day === 1
                ? 'No measured sales pace yet. The opening plan has no trend.'
                : day === 14
                  ? `Days 1–14 including launch preparation · ${orders.current} orders in 14 days.`
                  : `Days 15–21 · ${orders.current} − ${prior} = ${gain} orders in 7 days.`,
    };
}

function interval(a: string, b: string) {
    return (
        (Date.parse(b + 'T00:00:00Z') - Date.parse(a + 'T00:00:00Z')) / 86400000
    );
}

export function projectPaces(plan: Plan, reviews: History[]): PaceInput[] {
    const { dashboard, day, days: deadline } = plan;
    const unit = plan.periodDays > 1 ? 'period' : 'day';
    const prior = reviews.at(-2),
        latest = reviews.at(-1);
    const dated =
        latest?.cutoff === `${unit === 'day' ? 'Day' : 'Period'} ${day}`
            ? latest
            : undefined;
    const window = dated ? interval(dated.date, dated.next) : 0;
    const base = {
        day,
        deadline,
        unit,
        ...(window > 0 ? { window, next: dated?.next } : {}),
    };
    const rows: PaceInput[] = [];

    for (const label of new Set([plan.outcome, ...plan.leads])) {
        const metric = dashboard.find((m) => m.label === label);

        if (!metric || metric.currency) {
            continue;
        }

        const match = (review?: History) =>
            review?.scoreboard.find(
                (m) =>
                    m.label === label &&
                    !m.currency &&
                    m.target === metric.target,
            );
        const a = match(prior),
            b = match(dated);
        const priorPeriod = prior?.cutoff.match(
            unit === 'day' ? /^Day (\d+)$/ : /^Period (\d+)$/,
        );
        const span =
            day === deadline
                ? dated && prior
                    ? interval(prior.date, dated.date)
                    : 0
                : priorPeriod
                  ? day - Number(priorPeriod[1])
                  : 0;
        const valid = !!(
            a &&
            b &&
            span > 0 &&
            b.current === metric.current &&
            b.current >= a.current
        );
        rows.push({
            ...base,
            label: metric.label,
            current: metric.current,
            target: metric.target,
            observed: valid && a && b ? (b.current - a.current) / span : null,
            basis:
                valid && prior && dated && a && b
                    ? `${prior.date} to ${dated.date} · ${b.current} − ${a.current} = ${b.current - a.current} in ${span} ${day === deadline ? 'calendar days' : unit + 's'}.`
                    : 'No comparable pair of dated reviews for this cutoff.',
        });
    }

    if (plan.ends.length) {
        rows.push({
            ...base,
            label: 'Completed tasks',
            work: true,
            current: plan.complete,
            target: plan.ends.length,
            observed: null,
            basis: 'Task counts do not establish a delivery pace. Tasks may vary in effort.',
        });
    }

    return rows;
}

export function includeForecasts(items: ExceptionItem[], inputs: PaceInput[]) {
    for (const input of inputs) {
        const { time, projected } = pace(input);

        if (
            time > 0 &&
            projected !== null &&
            projected < input.target &&
            !items.some(
                (i) => i.label === input.label && i.kind === 'Intervention',
            )
        ) {
            items.push({
                kind: 'Forecast risk',
                label: input.label,
                detail:
                    'Projected ' +
                    Number(projected.toFixed(1)) +
                    ' of ' +
                    input.target +
                    ' at the observed pace. Review Pace & recovery.',
            });
        }
    }

    return items;
}
