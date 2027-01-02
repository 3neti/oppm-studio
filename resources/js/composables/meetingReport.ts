import { compareMeetings } from '@/routes/studio';

export type Metric = {
    label: string;
    unit: string;
    baseline: number | null;
    current: number | null;
    delta: number | null;
};
export type Comparison = {
    linked?: ([string, string, string][] | null)[];
    script: string;
    immediateRisks: string[];
    resolvedRisks: string[];
    actions: {
        change: string;
        before: string;
        after: string;
        decision: string;
        outcome: string;
        action: string;
        owner: string;
        due: string;
    }[];
    metrics: Record<string, Metric[]>;
    sheetChanged: boolean;
    details: { label: string; baseline: string; current: string }[];
};
export async function meetingReport(
    start: string,
    end: string,
    revision: string,
    signal: AbortSignal,
): Promise<Comparison> {
    const response = await fetch(
        compareMeetings.url(
            { earlier: start, later: end },
            { query: { revision } },
        ),
        {
            signal,
            headers: { Accept: 'application/json' },
        },
    );

    if (!response.ok) {
        throw new Error();
    }

    return response.json();
}
