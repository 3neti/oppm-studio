export const top = 96.375;
export const height = 214.5;
export const riskTop = 322.125;
export const riskPitch = 9.75;
export const dashboardTop = 473.625;
export const dashboardPitch = (529 - dashboardTop) / 4;
export const summaryTop = 529.5;
export const grid = [31, 41, 690, 531];
export function regions(pitch: number) {
    const task = (number: number, count = 1) => [
        93.375,
        top + (number - 1) * pitch,
        621,
        count * pitch,
    ];

    const summary = (index: number) => [
        36.375,
        summaryTop + index * riskPitch,
        678,
        riskPitch,
    ];
    const metric = (index: number, count = 1) => [
        350.25,
        dashboardTop + index * dashboardPitch,
        364.125,
        count * dashboardPitch,
    ];
    const risk = (index: number) => [
        36.375,
        riskTop + index * riskPitch,
        678,
        riskPitch,
    ];

    return { task, metric, risk, summary };
}
export function orderEvidence(index: number, pitch: number) {
    const { task, metric, risk, summary } = regions(pitch);

    return [
        [[93.375, 65, 621, 20]],
        [metric(2), summary(0)],
        [task(9), metric(1), summary(1)],
        [task(1, 8), task(11), summary(0)],
        [[36.375, riskTop, 678, 3 * riskPitch], summary(1)],
        [task(12, 2), risk(0), summary(2)],
        [metric(2), summary(2), summary(3)],
    ][index];
}
