export type DailyLead = { label: string; daily: number };
export type SetupTask = {
    title: string;
    start: number;
    end: number;
    result: number;
    owner: number;
    lead?: string;
};
export function activityTitle({ label, daily }: DailyLead) {
    switch (label.trim().toLowerCase()) {
        case 'follow-ups':
            return (
                'Follow up with ' +
                daily +
                ' interested ' +
                (daily === 1 ? 'buyer' : 'buyers') +
                ' daily'
            );
        case 'product posts':
            return (
                'Publish ' +
                daily +
                ' product ' +
                (daily === 1 ? 'post' : 'posts') +
                ' daily'
            );
        case 'new contacts':
            return (
                'Contact ' +
                daily +
                ' potential ' +
                (daily === 1 ? 'customer' : 'customers') +
                ' daily'
            );
        default:
            return label.trim() + ' · ' + daily + ' per day';
    }
}
export function planActivity(
    tasks: SetupTask[],
    people: string[],
    leader: string,
    lead: DailyLead,
    days: number,
    owner: string,
    result: number,
) {
    const key = lead.label.trim().toLowerCase();

    if (
        !key ||
        !Number.isInteger(days) ||
        days < 1 ||
        days > 36 ||
        !Number.isInteger(lead.daily) ||
        lead.daily < 1
    ) {
        return 'Check the daily target and duration first.';
    }

    const title = activityTitle(lead);

    if (
        tasks.some(
            (t) =>
                t.lead === key ||
                t.title.trim().toLowerCase() === title.toLowerCase(),
        )
    ) {
        return 'This task is already on the plan.';
    }

    const empty = tasks.findIndex(
        (t) =>
            !t.title.trim() &&
            !t.lead &&
            t.start === 1 &&
            t.end === 1 &&
            !t.owner &&
            !t.result,
    );

    if (empty < 0 && tasks.length >= 22) {
        return 'Remove a task before adding another.';
    }

    const name = owner.trim();
    const team = [leader, ...people];
    let index = name
        ? team.findIndex(
              (person) => person.trim().toLowerCase() === name.toLowerCase(),
          )
        : 0;

    if (index < 0) {
        if (team.length >= 8) {
            return 'Choose an existing owner. All eight roles are in use.';
        }

        index = people.push(name);
    }

    const row = { title, start: 1, end: days, owner: index, result, lead: key };

    if (empty >= 0) {
        tasks.splice(empty, 1, row);
    } else {
        tasks.push(row);
    }

    return '';
}
