export const assignments = ['A', 'R', 'A/R', 'C', 'I'];
export const options: Record<string, string> = {
    A: 'Accountable',
    R: 'Responsible',
    'A/R': 'Both',
    C: 'Consulted',
    I: 'Informed',
};
export function assignmentWarnings(raci: Record<string, string>) {
    const values = Object.values(raci);
    const problems = [];

    if (values.filter((v) => v.includes('A')).length !== 1) {
        problems.push('Choose one accountable role.');
    }

    if (!values.some((v) => v.includes('R'))) {
        problems.push('Assign a responsible role.');
    }

    return problems;
}
