import type { MonthlyReport } from '@/composables/engineeringForecast';
const prefix = 'studio.engineering.v1.';
export function readReports(project: string): MonthlyReport[] {
    const reports = JSON.parse(localStorage.getItem(prefix + project) ?? '[]');

    if (
        !Array.isArray(reports) ||
        reports.length > 8 ||
        !reports.every(
            (r) =>
                (!r?.approval ||
                    (Array.isArray(r.approval.owners) &&
                        r.approval.owners.length === 2 &&
                        r.approval.owners.every(
                            (o: unknown) => typeof o === 'string',
                        ) &&
                        Array.isArray(r.approval.savings) &&
                        r.approval.savings.length === 2 &&
                        r.approval.savings.every(Number.isFinite) &&
                        typeof r.approval.basis === 'string' &&
                        typeof r.approval.approvedAt === 'string')) &&
                Number.isInteger(r?.month) &&
                r.month >= 9 &&
                r.month <= 16 &&
                [r.actual, r.remaining, r.demo, r.planned].every(
                    Number.isFinite,
                ) &&
                Array.isArray(r.entries) &&
                r.entries.length === 2 &&
                r.entries.every(
                    (e: { actual: number; remaining: number }) =>
                        Number.isFinite(e?.actual) &&
                        Number.isFinite(e?.remaining),
                ),
        )
    ) {
        throw new Error('Invalid report history.');
    }

    return reports;
}
export function writeReports(
    project: string,
    prior: MonthlyReport[],
    reports: MonthlyReport[],
) {
    if (JSON.stringify(readReports(project)) !== JSON.stringify(prior)) {
        throw new Error('History changed. Reopen the monitor before saving.');
    }

    localStorage.setItem(prefix + project, JSON.stringify(reports));

    if (typeof window !== 'undefined') {
        window.dispatchEvent(new Event('engineering-change'));
    }
}
export function clearReports() {
    for (const key of Object.keys(localStorage)) {
        if (key.startsWith(prefix)) {
            localStorage.removeItem(key);
        }
    }
}
