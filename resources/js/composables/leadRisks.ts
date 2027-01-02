import type { SetupTask } from './leadTasks';

export type SetupRisk = {
    title: string;
    response: string;
    day: number;
    owner: number;
    result: number;
    source?: string;
};

const templates = new Map<string, [string, string, number]>([
    [
        'follow-ups',
        [
            'Too few interested buyers to follow up with',
            'Check the prospect list each morning and request referrals if it falls short.',
            3,
        ],
    ],
    [
        'product posts',
        [
            'Product photos or copy are not ready',
            'Prepare a week of posts in advance and keep a backup photo ready.',
            1,
        ],
    ],
    [
        'new contacts',
        [
            'The contact list runs out',
            'Check the remaining contacts and line up another source of prospects.',
            3,
        ],
    ],
    [
        'progress checks',
        [
            'Team updates arrive late',
            'Set a daily cutoff and name a backup for missing updates.',
            2,
        ],
    ],
    [
        'outreach',
        [
            'Key contacts are unavailable',
            'Confirm availability and identify an alternate contact.',
            1,
        ],
    ],
]);

export function leadRisk(task: SetupTask, days: number): SetupRisk | null {
    if (
        !task.lead ||
        !Number.isInteger(days) ||
        task.start < 1 ||
        task.end > days ||
        task.end < task.start ||
        !Number.isInteger(task.start) ||
        !Number.isInteger(task.end)
    ) {
        return null;
    }

    const [title, response, review] = templates.get(task.lead) ?? [
        'Daily target missed for ' + task.lead,
        'Check progress before the end of the day and arrange backup coverage.',
        2,
    ];

    return {
        source: task.lead,
        title,
        response,
        owner: task.owner,
        result: task.result,
        day: Math.min(task.end, task.start + review - 1),
    };
}
