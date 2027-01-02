type Mark = {
    tag: string;
    attrs: Record<string, string | number>;
    text?: string;
};

// Coordinates use the shared 690 × 531 example canvas, including rotated labels.
export function revealStep({ tag, attrs, text }: Mark) {
    const x = Number(attrs.x ?? attrs.cx),
        y = Number(attrs.y ?? attrs.cy);

    if (tag === 'line' || (tag === 'rect' && (y < 90 || y === 380.25))) {
        return 0;
    }

    if (y < 85) {
        return [
            'Project Leader:',
            'Project:',
            'Date:',
            'Project Objective:',
            'Work Plan',
        ].includes(text ?? '')
            ? 0
            : 1;
    }

    if (y < 97) {
        return 0;
    }

    if (y < 312) {
        return x >= 620 ? 6 : x >= 297 ? 5 : 4;
    }

    if (y < 353) {
        return 7;
    }

    if (attrs.transform) {
        return x < 94 ? 3 : x < 620 ? 5 : 6;
    }

    if (y < 400) {
        return 6;
    }

    if (x >= 350 && y >= 473 && y < 529) {
        return 2;
    }

    if (y >= 529 && y <= 568) {
        return 8;
    }

    return 0;
}

export function openingSheet(elements: Mark[]) {
    return elements.map((item) => {
        const { x, y } = item.attrs;

        if (item.tag !== 'text' || Number(y) < 45 || Number(y) > 80) {
            return item;
        }

        const date = Number(x) > 640 && /^Day 1 of \d+$/.test(item.text ?? '');

        return {
            ...item,
            attrs: { ...item.attrs, fill: '#103e36' },
            text: date ? item.text?.replace('Day 1 of', 'Day 0 of') : item.text,
        };
    });
}

export function dayZeroSheet(elements: Mark[]) {
    return openingSheet(elements).map((item) => ({
        ...item,
        step: revealStep(item),
    }));
}
