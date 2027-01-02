import housing from '../../oppm/housing-goal.json' with { type: 'json' };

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
        crews?: number;
        units_per_crew_month?: number;
        site?: string;
        approvals?: 'ready' | 'partial' | 'pending';
        approval_plan?: string;
        capacity?: string;
        funding?: string;
    };
    evidence?: string;
    recovery?: string;
    research?: string;
    checkpoint?: string;
    risk_response?: string;
};

export function housingGoal(input: string): PlanningBrief | null {
    const goal = input.trim();
    const match = goal
        .replace(/\s+/g, ' ')
        .match(new RegExp(housing.pattern, 'i'));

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
        | 'crews'
        | 'units_per_crew_month'
        | 'recovery'
        | 'research'
        | 'evidence'
        | 'capacity'
        | 'project_leader'
        | 'funding'
        | 'checkpoint'
        | 'risk_response',
        string
    >
>;
export type BriefQuestion = {
    key: keyof BriefAnswers;
    label: string;
    prompt: string;
    hint: string;
    options?: string[];
};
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

    for (const key of ['crews', 'units_per_crew_month'] as const) {
        const val = answers[key];

        if (val && /^[0-9]{1,5}$/.test(val)) {
            constraints[key] = Number(val);
        }
    }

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

    if (answers.recovery) {
        brief.recovery = answers.recovery;
    }

    if (answers.research) {
        brief.research = answers.research;
    }

    if (answers.evidence) {
        brief.evidence = answers.evidence;
    }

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
