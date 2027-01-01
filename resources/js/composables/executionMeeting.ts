import type { BoardDecision } from '../components/BoardDecisions.vue';
import type { ExceptionItem } from './executionExceptions';

export function meetingPriorities(items: ExceptionItem[]) {
    return items.filter(
        (item) => item.kind !== 'Recovered' && item.kind !== 'Met',
    );
}

export function meetingDraft(
    priority?: ExceptionItem,
    storeDay?: number,
    board?: BoardDecision,
) {
    if (storeDay === 1) {
        return {
            owner: 'Ana',
            action: 'Bring the paid order count and a sample of same-day replies to the launch review.',
        };
    }

    if (storeDay === 14 && priority?.label === 'Same-day replies') {
        return {
            owner: 'Ben',
            action: 'Cover afternoon inquiries and report the same-day reply rate and paid orders.',
        };
    }

    if (storeDay === 21 && priority?.label === 'Paid orders') {
        return {
            owner: 'Ana',
            action: 'Review failed payments with Cara and report checkout fixes and paid orders.',
        };
    }

    if (!priority) {
        return board
            ? { owner: board.owner, action: board.action }
            : { owner: '', action: '' };
    }

    const verb =
        priority.kind === 'Missing evidence'
            ? 'Collect and verify the dated reading for'
            : 'Report the corrective action and updated result for';

    return { owner: '', action: verb + ' ' + priority.label + '.' };
}
