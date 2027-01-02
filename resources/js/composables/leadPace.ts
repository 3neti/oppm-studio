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
