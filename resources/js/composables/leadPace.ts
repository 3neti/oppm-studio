export function leadPace(
    start: number,
    target: number | undefined,
    days: number,
) {
    if (
        !Number.isInteger(start) ||
        start < 0 ||
        !target ||
        !Number.isInteger(target) ||
        target < 1 ||
        !Number.isInteger(days) ||
        days < 1 ||
        days > 36
    ) {
        return null;
    }

    const remaining = Math.max(0, target - start);
    const low = Math.floor(remaining / days);
    const extra = remaining % days;

    return {
        remaining,
        average: remaining / days,
        low,
        extra,
        regular: days - extra,
    };
}

export const scoreDuration = 1250;

export function scoreFrame(value: number, target: number) {
    const count = Math.max(0, Math.round(value));
    const percent = Math.min(100, Math.max(0, (value / target) * 100));

    return { count, remaining: Math.max(0, target - count), percent };
}
