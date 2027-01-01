import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import type { ExecutionMapping } from './executionGuide';

type Metric = WeeklyReview['scoreboard'][number];
type Point = { target?: number; value: number; detail: string };
type Series = {
    title: string;
    label: string;
    points: (Point | null)[];
    percent: boolean;
    empty: string;
};
function unit(m: Metric) {
    return m.currency ? (m.currency_code ?? 'USD') : '';
}
export function executionTrends(
    history: WeeklyReview[],
    dashboard: Metric[],
    mapping: ExecutionMapping | null,
): Series[] {
    function measure(label: string | undefined, percent: boolean): Series {
        const current = dashboard.find((m) => m.label === label);
        const currency = current ? unit(current) : '';
        const amount = (n: number) =>
            (currency === 'USD' ? '$' : currency ? currency + ' ' : '') +
            n.toLocaleString('en-US');

        return {
            title: percent ? 'WIG progress' : 'Lead measure',
            label: label ?? '',
            percent,
            empty: current
                ? 'No matching snapshots.'
                : percent
                  ? 'Choose an outcome in Edit map.'
                  : 'Choose a lead metric in Edit map.',
            points: history.map((review) => {
                const m = review.scoreboard.find(
                    (item) =>
                        current &&
                        item.label === label &&
                        unit(item) === currency,
                );

                if (!m || m.target <= 0) {
                    return null;
                }

                const ratio = (100 * m.current) / m.target;

                return {
                    target: percent ? 100 : m.target,
                    value: percent ? ratio : m.current,
                    detail:
                        amount(m.current) +
                        ' / ' +
                        amount(m.target) +
                        (percent ? ' · ' + Math.round(ratio) + '%' : ''),
                };
            }),
        };
    }
    const leads = mapping?.leads?.length
        ? mapping.leads
        : [mapping?.lead_metric];

    return [
        measure(mapping?.outcome, true),
        ...leads.map((label) => measure(label, false)),
        {
            title: 'Commitment reliability',
            label: '',
            percent: true,
            empty: 'No commitments reviewed yet.',
            points: history.map(({ results }) => {
                if (!results.length) {
                    return null;
                }

                const done = results.filter((r) => r === 'Done').length;
                const value = (100 * done) / results.length;

                return {
                    value,
                    detail:
                        done +
                        ' / ' +
                        results.length +
                        ' done · ' +
                        Math.round(value) +
                        '%',
                };
            }),
        },
    ];
}

export function trendCharts(...args: Parameters<typeof executionTrends>) {
    return executionTrends(...args).map((series, index) => {
        const max = Math.max(
            series.percent ? 100 : 1,
            ...series.points.map((p) =>
                Math.max(p?.value ?? 0, p?.target ?? 0),
            ),
        );
        const coords = series.points.map((p, i) =>
            p
                ? {
                      label: series.percent
                          ? Math.round(p.value) + '%'
                          : p.value.toLocaleString('en-US', {
                                notation: 'compact',
                            }),
                      x:
                          series.points.length === 1
                              ? 160
                              : 14 + (i * 292) / (series.points.length - 1),
                      y: 83 - (65 * p.value) / max,
                  }
                : null,
        );
        const path = coords
            .map((p, i) =>
                p ? (coords[i - 1] ? 'L' : 'M') + p.x + ' ' + p.y : '',
            )
            .join(' ');

        return {
            ...series,
            coords,
            path,
            outcome: index === 0,
            step: index === 0 ? 0 : series.percent ? 5 : 2,
        };
    });
}
export type TrendChart = ReturnType<typeof trendCharts>[number];

export function presentationHistory(
    history: WeeklyReview[],
    dashboard: Metric[],
    mapping: ExecutionMapping | null,
) {
    if (history.length < 2) {
        return null;
    }

    const charts = trendCharts(history, dashboard, mapping).filter(
        (c) => c.path,
    );

    if (!charts.length) {
        return null;
    }

    return { charts, dates: history.map(({ date }) => ({ date })) };
}
export type PresentationHistory = NonNullable<
    ReturnType<typeof presentationHistory>
>;

export function trendHeadline(history: PresentationHistory, step: number) {
    const latest = history.dates.at(-1)?.date;
    const chart = history.charts.find(
        (c) => c.step === (step === 1 ? 0 : step),
    );
    const point = chart?.points.at(-1);

    if (!chart || !point) {
        return null;
    }

    if (step === 1) {
        return chart.label + ' · ' + point.detail + ' at ' + latest;
    }

    if (step === 5) {
        const prior = chart.points.at(-2);

        return (
            chart.title +
            ' · ' +
            (prior ? Math.round(prior.value) + '% → ' : '') +
            Math.round(point.value) +
            '%'
        );
    }

    return null;
}
