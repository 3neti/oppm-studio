import type { SetupTask } from './leadTasks';

const openingLabel = 'Day 0 · ';

// This prefix identifies the opening snapshot, not a review deadline.
export function forecastReviewText(note: string) {
    return note.startsWith(openingLabel)
        ? note.slice(openingLabel.length)
        : note;
}

export function openingForecast(
    measure: string,
    start: number,
    target: number,
    days: number,
    tasks: SetupTask[],
    scenario?: number,
) {
    if (
        !measure.trim() ||
        ![start, target, days].every(Number.isSafeInteger) ||
        start < 0 ||
        target <= start ||
        days < 2 ||
        days > 36
    ) {
        return null;
    }

    const day = Math.min(14, Math.ceil(days / 2));
    const checkpoint = start + Math.ceil(((target - start) * day) / days);
    const actions = new Map([
        ['follow-ups', 'ask for referrals'],
        ['product posts', 'test a new post'],
        ['new contacts', 'try another prospect list'],
        ['outreach', 'contact alternates'],
        ['progress checks', 'follow up on missing updates'],
    ]);
    const steps = [
        ...new Set(
            tasks
                .filter((t) => t.start <= day + 1 && t.end > day)
                .map((t) => actions.get(t.lead ?? ''))
                .filter(Boolean),
        ),
    ].slice(0, 2);
    const action = steps.join(' and ') || 'review blockers and reassign work';
    const intro =
        openingLabel +
        measure.trim() +
        ' ' +
        start +
        '/' +
        target +
        ' by Day ' +
        days +
        '. ';
    const rule =
        'Day ' +
        day +
        ' target ' +
        checkpoint +
        '. If below ' +
        checkpoint +
        ', ';
    const draft = intro + rule + action + '.';
    const valid =
        Number.isSafeInteger(scenario) &&
        scenario !== undefined &&
        scenario >= start;
    const gap = valid ? checkpoint - scenario : 0;
    const remaining = valid ? Math.max(0, target - scenario) : 0;

    return {
        day,
        checkpoint,
        draft:
            draft.length <= 160
                ? draft
                : openingLabel +
                  start +
                  '/' +
                  target +
                  ' by Day ' +
                  days +
                  '. ' +
                  rule +
                  'review blockers.',
        gap,
        valid,
        remaining,
        left: days - day,
        pace: Math.ceil((remaining * 100) / (days - day)) / 100,
    };
}
