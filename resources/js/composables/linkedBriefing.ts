import type { Report } from '@/components/ChildReport.vue';

function count(n: number, label: string, plural = label + 's') {
    return n + ' ' + (n === 1 ? label : plural);
}

export function linkedBriefing(
    report: Report,
    title: string,
    parent?: {
        dashboard: Report['metrics'];
        currentStats: { complete: number; tasks: number };
    },
) {
    const reported = parent?.dashboard.find(
        (m) => m.label === 'Completed' && !m.currency,
    );
    const warning =
        parent &&
        reported &&
        reported.target === parent.currentStats.tasks &&
        reported.current !== parent.currentStats.complete
            ? 'Parent dashboard shows ' +
              reported.current +
              ' completed. The grid shows ' +
              parent.currentStats.complete +
              '. Reconcile these counts before reporting progress.'
            : '';

    const complete = report.counts.complete ?? 0;
    const money = (value: number, code = 'USD') =>
        (code === 'USD' ? '$' : code + ' ') + value.toLocaleString('en-US');
    const funding = report.metrics.find(
        (m) => m.label === 'Total received' && m.currency,
    );
    const kits = report.metrics.find((m) => m.label === 'Qualified kits');
    const demos = report.metrics.find((m) => m.label === 'Demo packages');
    const score = [
        kits && kits.current + ' of ' + kits.target + ' kits qualified',
        demos && demos.current + ' of ' + demos.target + ' demo packages',
        funding &&
            money(funding.current, funding.currency_code) +
                ' of ' +
                money(funding.target, funding.currency_code) +
                ' received',
    ]
        .filter(Boolean)
        .join(' · ');
    const open = report.recoveries.filter((t) => !t.closedOn);
    const verified = report.recoveries.filter(
        (t) =>
            t.status === 'Closed' &&
            t.closedOn &&
            t.history.at(-1)?.review &&
            t.history.some((e) => e.evidence),
    );
    const accepted = open.filter((t) =>
        ['Accepted', 'Evidence submitted', 'Evidence returned'].includes(
            t.status,
        ),
    );
    const pending = open.filter(
        (t) => t.status === 'Evidence submitted',
    ).length;
    const returned = open.filter((t) =>
        ['Evidence returned', 'Reopened'].includes(t.status),
    ).length;
    const submitted = open.filter((t) => t.status === 'Submitted').length;
    const immediate = report.risks.filter((r) => r.status === 'immediate');
    const mismatches = report.flags.filter((f) => f.kind === 'Mismatch');
    const escalate = report.flags.filter((f) => f.kind === 'Escalate');
    const progress =
        complete +
        ' of ' +
        report.total +
        ' tasks complete · ' +
        (report.counts.in_progress ?? 0) +
        ' underway';
    const exposure = [
        count(mismatches.length, 'discrepancy', 'discrepancies'),
        count(escalate.length, 'escalation signal'),
        count(immediate.length, 'immediate risk'),
    ].join(' · ');
    const closures = count(verified.length, 'verified closure');
    const recovery = [
        count(open.length, 'open action'),
        count(accepted.length, 'accepted plan'),
        pending && pending + ' awaiting evidence review',
        returned && returned + ' returned for revision',
        submitted && submitted + ' awaiting plan review',
        closures,
    ]
        .filter(Boolean)
        .join(' · ');
    const status = report.parentStatus.replaceAll('_', ' ');
    const next = pending
        ? 'Review the submitted evidence.'
        : submitted
          ? 'Decide whether to accept the recovery plan.'
          : returned
            ? 'Confirm the revised submission date.'
            : open.length
              ? 'Confirm the owner and delivery date for outstanding actions.'
              : mismatches.length
                ? 'Reconcile the parent task with the child plan.'
                : escalate.length
                  ? 'Agree on a response to the remaining risks.'
                  : 'Confirm the next review date.';
    const actions = [...open, ...verified].map((t) => {
        const latest = t.history.at(-1);
        const plan = t.history.filter((e) => e.plan).at(-1);
        const evidence = t.history.filter((e) => e.evidence).at(-1);

        return {
            id: t.id,
            title: t.title,
            status: t.status === 'Closed' ? 'Verified closure' : t.status,
            owner: t.owner,
            due: t.due,
            action: t.action,
            plan: plan?.plan,
            finish: plan?.finish,
            reference: evidence?.reference,
            decision: latest?.review ?? latest?.feedback,
            actor: latest?.actor,
            closedOn: t.closedOn,
        };
    });
    // Only aggregate facts enter the audience window.
    const audience = [
        'Parent task ' + status + ' · ' + progress,
        score,
        kits
            ? kits.current + ' of ' + kits.target + ' kits qualified'
            : progress,
        progress,
        exposure,
        recovery,
        next + ' ' + closures + '.',
    ].map((line) => (line ? title + ' · ' + line : ''));

    return {
        digest: report.digest,
        revision: report.revision,
        title,
        warning,
        progress,
        score,
        exposure,
        recovery,
        next,
        actions,
        audience,
        status,
        immediate,
        flags: report.flags,
        leader: report.leader,
        date: report.date,
        savedAt: report.savedAt,
    };
}
