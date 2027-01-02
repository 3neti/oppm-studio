import type { reviewRows } from './proposalReview';
import type { Change, Slot } from './scheduleRefinement';

const duration = ([start, end]: number[]) => end - start + 1;
const overlap = (a: number[], b: number[]) =>
    Math.max(a[0], b[0]) <= Math.min(a[1], b[1]);

export function proposalImpact(
    rows: ReturnType<typeof reviewRows>,
    slots: Slot[],
    changes: Change[],
    bicycle: boolean,
) {
    const tasks = slots
        .filter((s) => s.group === 'initiatives')
        .map((s) => {
            const after = changes.find((c) => c.id === s.id)?.after ?? s.before;
            const owners = Object.entries(
                rows.initiatives[s.index].item.raci ?? {},
            )
                .filter(([, role]) => role.includes('R'))
                .map(([code]) => code);

            return {
                ...s,
                after,
                owners,
                old: duration(s.before),
                now: duration(after),
                rate: duration(s.before) / duration(after),
            };
        });
    const compressed = tasks.filter((t) => t.rate > 1);
    const resources = Array.from(
        new Set(
            tasks.filter((t) => t.after !== t.before).flatMap((t) => t.owners),
        ),
    ).map((code) => {
        const assigned = tasks.filter((t) => t.owners.includes(code));
        function peak(key: 'before' | 'after') {
            return assigned
                .map((task) => {
                    const month = task[key][0];
                    const active = assigned.filter(
                        (t) => t[key][0] <= month && month <= t[key][1],
                    );

                    return {
                        month,
                        end: Math.min(...active.map((t) => t[key][1])),
                        ids: active.map((t) => t.id).join(' + '),
                        load: active.reduce(
                            (sum, t) =>
                                sum +
                                (key === 'before' ? 1 : t.rate) /
                                    t.owners.length,
                            0,
                        ),
                    };
                })
                .sort((a, b) => b.load - a.load)[0];
        }

        return {
            code,
            name:
                rows.stakeholders.find((r) => r.item.code === code)?.item
                    .name ?? code,
            prior: peak('before'),
            next: peak('after'),
        };
    });
    const warnings: string[] = [];

    for (const t of tasks) {
        if (!t.owners.length) {
            warnings.push(
                t.id +
                    ' has no responsible role. Assign one before estimating capacity.',
            );
        }
    }

    for (const { name, prior, next } of resources) {
        if (next.ids.includes('+') && next.load > prior.load) {
            const window =
                next.month === next.end
                    ? 'M' + next.month
                    : 'M' + next.month + '–' + next.end;
            warnings.push(
                `${name} · ${next.ids} overlap in ${window}. Check whether the team can cover both or stagger the work.`,
            );
        }
    }

    if (bicycle) {
        const find = (id: number) => tasks.find((t) => t.id === 'T' + id);
        const review = find(9),
            venue = find(11),
            clearance = find(12),
            rehearsal = find(13),
            demo = find(14);

        if (review && venue && overlap(review.after, venue.after)) {
            warnings.push(
                `Review and venue confirmation overlap in M${Math.max(review.after[0], venue.after[0])}. Keep the booking flexible until findings are resolved.`,
            );
        }

        for (const [first, second] of [
            [9, 10],
            [10, 12],
            [11, 12],
        ]) {
            const a = find(first),
                b = find(second);

            if (!a || !b) {
                warnings.push(`Check missing work in T${first} → T${second}.`);
            } else if (a.after[1] >= b.after[0]) {
                warnings.push(
                    `Possible conflict · T${first} may still be open when T${second} starts. Confirm the handoff.`,
                );
            }
        }

        if (clearance && rehearsal && demo) {
            const slack =
                demo.after[0] - clearance.after[1] - rehearsal.now - 1;
            warnings.push(
                `Clearance by M${clearance.after[1]} leaves ${slack} full months of buffer before the M${demo.after[0]} demo, allowing for rehearsal. ` +
                    (slack === 0
                        ? `A one-month clearance delay pushes the earliest demo to M${demo.after[0] + 1}. `
                        : '') +
                    'Confirm external lead times and keep the go/no-go decision.',
            );
        }
    }

    return {
        compressed,
        resources,
        warnings,
        last: Math.max(0, ...tasks.map((t) => t.after[1])),
    };
}
