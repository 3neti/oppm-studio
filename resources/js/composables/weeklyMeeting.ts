import type { WeeklyReview } from '../components/ExecutionReview.vue';
import type { executionGuide } from './executionGuide';

export type MeetingContext = Omit<
    ReturnType<typeof executionGuide>['scoreboard'],
    'dashboard' | 'outcome'
> & {
    project: string;
    outcome: string | null;
    ordersAt14: number | null;
    actions: { id: string; owner: string; action: string; due: string }[];
};

export function meetingAccountability(
    review: WeeklyReview,
    previous?: WeeklyReview,
) {
    const prior =
        previous?.commitments.map((item, i) =>
            [review.results[i] || 'Unrecorded', item.owner, item.action].join(
                ' · ',
            ),
        ) ?? [];
    const carried = review.results.filter(
        (result) => result === 'Carry forward',
    ).length;
    const next = review.commitments.map((c, i) =>
        [i < carried ? 'Carried' : 'New', c.owner, c.action].join(' · '),
    );
    const actions =
        review.meeting?.actions.map((item) =>
            [
                review.decisionResults?.[item.id] ?? 'Unrecorded',
                item.owner,
                'Due ' + item.due,
                item.action,
            ].join(' · '),
        ) ??
        Object.values(review.decisionResults ?? {}).map(
            (result) => result + ' · Board action details unavailable',
        );

    return { prior, next, actions };
}
