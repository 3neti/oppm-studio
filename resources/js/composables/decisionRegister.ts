import type { BoardDecision } from '@/components/BoardDecisions.vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';

export const statuses = ['Overdue', 'Outstanding', 'Completed'] as const;

export function decisionRegister(
    items: BoardDecision[],
    reviews: WeeklyReview[],
    date: string,
) {
    return items
        .filter((item) => item.date <= date)
        .map((item) => {
            const completed = item.closedOn && item.closedOn <= date;
            const status = completed
                ? statuses[2]
                : item.due < date
                  ? statuses[0]
                  : statuses[1];
            const history = reviews
                .filter(
                    (review) =>
                        review.date >= item.date &&
                        review.date <= date &&
                        (!item.closedOn || review.date <= item.closedOn) &&
                        review.decisionResults?.[item.id],
                )
                .map((review) => ({
                    date: review.date,
                    result: review.decisionResults![item.id],
                }));

            return { ...item, status, history };
        })
        .sort(
            (a, b) =>
                statuses.indexOf(a.status) - statuses.indexOf(b.status) ||
                a.due.localeCompare(b.due),
        );
}

export function localDay(now = new Date()) {
    return new Date(now.getTime() - now.getTimezoneOffset() * 60000)
        .toISOString()
        .slice(0, 10);
}

export function boardFollowUp(
    items: BoardDecision[],
    reviews: WeeklyReview[],
    date = localDay(),
) {
    const rows = decisionRegister(items, reviews, date);

    if (!rows.length) {
        return null;
    }

    const counts = statuses
        .map(
            (status) =>
                rows.filter((row) => row.status === status).length +
                ' ' +
                status.toLowerCase(),
        )
        .join(' · ');
    const first = rows[0];
    const prompt =
        first.status === 'Overdue'
            ? 'Ask ' + first.owner + ' for a recovery date.'
            : first.status === 'Outstanding'
              ? 'Confirm the deadline with ' + first.owner + '.'
              : 'All prior actions are closed.';

    return { date, counts, prompt, rows };
}

export function meetingSummary(
    items: BoardDecision[],
    reviews: WeeklyReview[],
    date: string,
) {
    const rows = decisionRegister(items, reviews, date);
    const review = reviews.filter((entry) => entry.date <= date).at(-1);

    return {
        next: review && review.next > date ? review.next : null,
        decisions: rows.filter((row) => row.date === date),
        open: rows.filter(
            (row) => row.date < date && row.status !== 'Completed',
        ),
        closed: rows.filter((row) => row.date < date && row.closedOn === date),
    };
}
