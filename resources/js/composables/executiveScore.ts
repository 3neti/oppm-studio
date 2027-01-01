import type { BoardDecision } from '../components/BoardDecisions.vue';
import type { ScoreRow } from './executionScoreboard';

export function executiveScore(
    rows: ScoreRow[],
    projection: number | null,
    deadline: boolean,
    actions: BoardDecision[] = [],
) {
    const goal = rows.find((r) => r.role === 'Outcome');
    const open = actions
        .filter((a) => !a.closedOn)
        .sort((a, b) => a.due.localeCompare(b.due))[0];
    const misses = rows.filter((r) => r.verdict === 'Behind');
    const lead =
        misses.find((r) => r.role === 'Lead') ??
        rows.find((r) => r.role === 'Lead');
    const target = goal?.inverse?.reading;
    const atRisk =
        goal?.reading != null &&
        target != null &&
        projection !== null &&
        projection < goal.reading + target;
    const state =
        !goal || goal.reading === null
            ? 'No reading'
            : goal.verdict === 'Behind'
              ? 'Off target'
              : misses.length || open
                ? 'Needs action'
                : atRisk
                  ? 'At risk'
                  : target === 0
                    ? 'Target reached'
                    : deadline || goal.gap === null
                      ? 'No checkpoint'
                      : 'On track';
    const tone =
        state === 'Off target'
            ? 'red'
            : state === 'Needs action' || state === 'At risk'
              ? 'amber'
              : state === 'On track' || state === 'Target reached'
                ? 'green'
                : 'neutral';

    return { goal, lead, open, misses, state, tone };
}
