const outcomes = {
    sell: 'sold',
    plant: 'planted',
    deliver: 'delivered',
    ship: 'shipped',
    recruit: 'recruited',
    train: 'trained',
    complete: 'completed',
};

// Match one count and one deadline. Leave ambiguous goals to the regular guide.
export function wigSuggestion(goal: string) {
    const match = goal
        .trim()
        .replace(/\s+/g, ' ')
        .match(
            /^(?:(?:i|we) (?:want|need|plan|aim) to )?(sell|plant|deliver|ship|recruit|train|complete) ([1-9]\d{0,8}|[1-9]\d{0,2}(?:,\d{3}){1,2}) ([a-z-]+(?: [a-z-]+){0,2}) (?:in|within|over|by day) ([1-9]\d?)( days?)?[.!]?$/i,
        );

    if (!match) {
        return null;
    }

    const [, action, amount, subject, duration, suffix] = match;
    const byDay = / by day /i.test(match[0]);

    if (
        byDay === Boolean(suffix) ||
        Number(duration) > 36 ||
        /\b(and|or|per|each|every|in|by|at|for|a|an|the|to)\b/i.test(subject)
    ) {
        return null;
    }

    const unit = subject.toLowerCase();
    const verb = outcomes[action.toLowerCase() as keyof typeof outcomes];
    const measure = unit[0].toUpperCase() + unit.slice(1) + ' ' + verb;

    if (measure.length > 18) {
        return null;
    }

    const target = Number(amount.replaceAll(',', ''));
    const days = Number(duration);

    return {
        measure,
        target,
        days,
        question: 'How many ' + unit + ' have you ' + verb + ' so far?',
        summary:
            'You’re aiming for ' +
            target.toLocaleString('en-US') +
            ' ' +
            unit +
            ' ' +
            verb +
            ' in ' +
            days +
            (days === 1 ? ' day.' : ' days.'),
    };
}

// Only a complete goal can advance the guide. Partial matches are display-only.
export function goalPreview(input: string) {
    const goal = input.trim().replace(/\s+/g, ' ');

    if (!goal) {
        return null;
    }

    const complete = wigSuggestion(goal);

    if (complete) {
        return { goal, ...complete };
    }

    const prefix = goal.split(/\s+(?:in|within|over|by day)\b/i)[0];
    const partial = wigSuggestion(prefix + ' in 1 day');
    const count = goal.match(
        /^(?:(?:i|we) (?:want|need|plan|aim) to )?(?:sell|plant|deliver|ship|recruit|train|complete) ([1-9]\d{0,8})$/i,
    );

    return {
        goal,
        measure: partial?.measure,
        target: partial?.target ?? (count ? Number(count[1]) : undefined),
        days: undefined,
    };
}
