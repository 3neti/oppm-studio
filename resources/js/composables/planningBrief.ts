export type BriefDuration = {
    value: number;
    unit: 'day' | 'week' | 'month' | 'year';
};
export type PlanningBrief = {
    goal: string;
    duration?: BriefDuration;
    outcome?: {
        measure?: string;
        target?: number;
        baseline?: number;
        completion?: string;
    };
    start_date?: string;
    project_leader?: string;
    constraints?: {
        site?: string;
        approvals?: 'ready' | 'partial' | 'pending';
        approval_plan?: string;
        capacity?: string;
        funding?: string;
    };
    checkpoint?: string;
    risk_response?: string;
};

export function housingGoal(input: string): PlanningBrief | null {
    const goal = input.trim();
    const match = goal
        .replace(/\s+/g, ' ')
        .match(
            /^(?:(?:I|We) (?:want|need|plan|aim) to )?(?:build|construct|deliver) ([1-9]\d{0,8}) (housing units?|homes?|houses?) (?:in|within|over) (an?|one|[1-9]\d{0,3}) (day|week|month|year)s?[.!]?$/i,
        );

    if (!match) {
        return null;
    }

    return {
        goal,
        outcome: { measure: match[2].toLowerCase(), target: Number(match[1]) },
        duration: {
            value: Number(match[3]) || 1,
            unit: match[4].toLowerCase() as BriefDuration['unit'],
        },
    };
}

export function spanLabel(duration: BriefDuration) {
    return (
        duration.value + ' ' + duration.unit + (duration.value === 1 ? '' : 's')
    );
}

export type BriefAnswers = Partial<
    Record<
        | 'completion'
        | 'baseline'
        | 'start_date'
        | 'site'
        | 'approvals'
        | 'approval_plan'
        | 'capacity'
        | 'project_leader'
        | 'funding'
        | 'checkpoint'
        | 'risk_response',
        string
    >
>;
type BriefQuestion = {
    key: keyof BriefAnswers;
    label: string;
    prompt: string;
    hint: string;
    options?: string[];
};
export function housingQuestions(answers: BriefAnswers): BriefQuestion[] {
    const questions: BriefQuestion[] = [
        {
            key: 'completion',
            label: 'Completion',
            prompt: 'What counts as a completed housing unit?',
            hint: 'Choose the milestone that counts toward your target.',
            options: [
                'Construction finished',
                'Final inspection passed',
                'Signed handover',
            ],
        },
        {
            key: 'baseline',
            label: 'Starting count',
            prompt:
                answers.completion === 'Signed handover'
                    ? 'How many units already have a signed handover?'
                    : 'How many units already count toward the target?',
            hint: 'Enter 0 only if none qualify. Leave this open if the count is unknown.',
        },
        {
            key: 'start_date',
            label: 'Start date',
            prompt: 'When does the delivery period start?',
            hint: 'Use the agreed start date. You can leave it open.',
        },
        {
            key: 'site',
            label: 'Site readiness',
            prompt: 'Which sites are ready for work?',
            hint: 'Include available lots, access and outstanding site preparation.',
        },
        {
            key: 'approvals',
            label: 'Approvals',
            prompt: 'Are the required approvals in place?',
            hint: 'Consider permits and approvals for the proposed work.',
            options: ['ready', 'partial', 'pending'],
        },
    ];

    if (answers.approvals === 'pending' || answers.approvals === 'partial') {
        questions.push({
            key: 'approval_plan',
            label: 'Approval follow-up',
            prompt: 'Who will follow up on missing approvals, and when?',
            hint: 'Identify the dependency and the next review date.',
        });
    }

    questions.push(
        {
            key: 'capacity',
            label: 'Delivery capacity',
            prompt: 'How many units can your crews deliver per month?',
            hint: 'Include crew count, parallel work and expected output. A target alone does not establish capacity.',
        },
        {
            key: 'project_leader',
            label: 'Project lead',
            prompt: 'Who is accountable for delivery?',
            hint: 'Enter a confirmed name or role.',
        },
        {
            key: 'funding',
            label: 'Funding',
            prompt: 'What funding is available?',
            hint: 'Distinguish the budget from funds available now. Include currency and any release conditions.',
        },
        {
            key: 'checkpoint',
            label: 'First checkpoint',
            prompt: 'What should be complete at the first review?',
            hint: 'Give a date or project period and a measurable target. Allow for mobilization.',
        },
        {
            key: 'risk_response',
            label: 'Risk and response',
            prompt: 'What could delay delivery, and who should act?',
            hint: 'Describe one risk, its trigger, the response and its owner.',
        },
    );

    return questions;
}

export function prepareBrief(
    seed: PlanningBrief,
    answers: BriefAnswers,
): PlanningBrief {
    const {
        completion,
        baseline,
        start_date,
        project_leader,
        site,
        approvals,
        approval_plan,
        capacity,
        funding,
        checkpoint,
        risk_response,
    } = answers;
    const outcome = { ...seed.outcome };

    if (completion) {
        outcome.completion = completion;
    }

    if (baseline && /^\d+$/.test(baseline) && Number(baseline) <= 999999999) {
        outcome.baseline = Number(baseline);
    }

    const constraints = { ...seed.constraints };

    if (site) {
        constraints.site = site;
    }

    if (
        approvals === 'ready' ||
        approvals === 'partial' ||
        approvals === 'pending'
    ) {
        constraints.approvals = approvals;
    }

    if (constraints.approvals === 'ready') {
        delete constraints.approval_plan;
    } else if (approval_plan) {
        constraints.approval_plan = approval_plan;
    }

    const brief = { ...seed };

    if (capacity) {
        constraints.capacity = capacity;
    }

    if (funding) {
        constraints.funding = funding;
    }

    if (Object.keys(outcome).length) {
        brief.outcome = outcome;
    }

    if (Object.keys(constraints).length) {
        brief.constraints = constraints;
    }

    if (start_date) {
        brief.start_date = start_date;
    }

    if (project_leader) {
        brief.project_leader = project_leader;
    }

    if (checkpoint) {
        brief.checkpoint = checkpoint;
    }

    if (risk_response) {
        brief.risk_response = risk_response;
    }

    return brief;
}

// V1 has only nested mappings, positive keys from the contract and string or integer values.
export function briefYaml(brief: PlanningBrief) {
    function mapping(value: object, pad: string): string {
        return Object.entries(value)
            .map(
                ([key, item]) =>
                    pad +
                    key +
                    ':' +
                    (typeof item === 'object'
                        ? '\n' + mapping(item, pad + '  ')
                        : ' ' + JSON.stringify(item)),
            )
            .join('\n');
    }

    return mapping({ brief }, '') + '\n';
}
