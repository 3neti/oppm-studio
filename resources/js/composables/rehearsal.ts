export function rehearsalSchedule(steps: { time: string }[]) {
    const ends = steps.map(({ time }) => {
        const [minutes, seconds] = time.split('–')[1].split(':').map(Number);

        return 60 * minutes + seconds;
    });
    const duration = ends[ends.length - 1];

    return {
        duration,
        start: (index: number) => ends[index - 1] ?? 0,
        at(elapsed: number) {
            const remaining = Math.max(0, duration - elapsed);
            const index =
                remaining === 0
                    ? ends.length - 1
                    : ends.findIndex((end) => elapsed < end);

            return {
                index,
                remaining,
                stepSeconds: Math.max(0, Math.ceil(ends[index] - elapsed)),
            };
        },
    };
}
