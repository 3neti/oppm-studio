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

export function landingSheet(
    elements: Mark[],
    draft: { goal: string; measure?: string; target?: number; days?: number },
) {
    // Keep the shared frame, replacing the example's vertical period dividers.
    const left = 350.625;
    const width = 270;
    const marks: Mark[] = elements.filter((mark) => {
        const { x1, x2, y1 } = mark.attrs;

        return (
            revealStep(mark) === 0 &&
            !(
                mark.tag === 'line' &&
                x1 === x2 &&
                Number(x1) > left &&
                Number(x1) < 620.25 &&
                (y1 === 96 || y1 === 390.75)
            )
        );
    });
    function highlight(x: number, y: number, w: number, height: number) {
        marks.push({
            tag: 'rect',
            attrs: { x, y, width: w, height, fill: '#10b981', opacity: 0.13 },
        });
    }
    highlight(174, 65, 535, 14);

    function label(x: number, y: number, text: string, size = 9) {
        marks.push({
            tag: 'text',
            attrs: {
                x,
                y,
                'font-family': 'Arimo, sans-serif',
                'font-size': size,
                'font-weight': 'bold',
                fill: '#006750',
            },
            text,
        });
    }
    label(
        175,
        75,
        draft.goal.length > 60 ? draft.goal.slice(0, 59) + '…' : draft.goal,
    );

    if (draft.days) {
        highlight(352, 393, 267, 65);
        label(651, 57, 'Day 0 of ' + draft.days);

        for (let n = 1; n <= draft.days; n++) {
            const period = width / draft.days;
            const x = left + (n - 0.5) * period + 2.25;

            if (n > 1) {
                const divider = left + (n - 1) * period;

                for (const [y1, y2] of [
                    [96, 311.25],
                    [390.75, 460.125],
                ]) {
                    marks.push({
                        tag: 'line',
                        attrs: {
                            x1: divider,
                            x2: divider,
                            y1,
                            y2,
                            stroke: '#d7d7d7',
                            'stroke-width': 0.75,
                        },
                    });
                }
            }

            marks.push({
                tag: 'text',
                attrs: {
                    x,
                    y: 425,
                    transform: 'rotate(-90 ' + x + ' 425)',
                    'font-size': 6.75,
                    fill: '#006750',
                },
                text: 'Day ' + n,
            });
        }
    }

    if (draft.target) {
        highlight(352, 473, 361, 12);
        label(355, 481, draft.measure ?? 'Goal', 7);
        label(644, 481, String(draft.target), 8);
    }

    return marks;
}

// The renderer places one objective circle at each Day 0 task's vertical center.
export function taskReveal(elements: Mark[], rows: number[]) {
    const centers = Array.from(
        new Set(
            elements
                .filter(
                    (m) =>
                        m.tag === 'circle' &&
                        Number(m.attrs.cx) < 94 &&
                        Number(m.attrs.cy) > 96 &&
                        Number(m.attrs.cy) < 311.25,
                )
                .map((m) => Number(m.attrs.cy)),
        ),
    ).sort((a, b) => a - b);

    return rows.flatMap((row) => {
        const center = centers[row];

        if (center === undefined) {
            return [];
        }

        const labels: number[] = [],
            circles: number[] = [],
            squares: number[] = [];
        elements.forEach(({ tag, attrs }, index) => {
            const y = Number(attrs.y);

            if (
                tag === 'circle' &&
                Number(attrs.cx) < 94 &&
                Number(attrs.cy) === center
            ) {
                circles.push(index);
            }

            if (tag === 'text' && Math.abs(y - center) < 4) {
                labels.push(index);
            }

            if (
                tag === 'rect' &&
                Number(attrs.width) === 5 &&
                Number(attrs.height) === 5 &&
                Number(attrs.x) > 350 &&
                Math.abs(y + 2.5 - center) < 0.01
            ) {
                squares.push(index);
            }
        });
        squares.sort(
            (a, b) => Number(elements[a].attrs.x) - Number(elements[b].attrs.x),
        );

        return [{ center, labels, circles, squares }];
    });
}

export function animateTaskRows(
    svg: SVGSVGElement,
    reveals: ReturnType<typeof taskReveal>,
) {
    const parts = svg.children;

    for (const { center, labels, circles, squares } of reveals) {
        const band = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'rect',
        );

        for (const [key, value] of Object.entries({
            x: 37,
            y: center - 4.5,
            width: 676,
            height: 9,
            fill: '#10b981',
            opacity: 0,
        })) {
            band.setAttribute(key, String(value));
        }

        svg.append(band);
        const flash = band.animate(
            [{ opacity: 0 }, { opacity: 0.19, offset: 0.15 }, { opacity: 0 }],
            1600,
        );
        flash.onfinish = flash.oncancel = () => band.remove();

        for (const index of labels) {
            parts[index].animate(
                [
                    { opacity: 0, transform: 'translateX(-5px)' },
                    { opacity: 1, transform: 'translateX(0)' },
                ],
                { duration: 360, easing: 'ease-out' },
            );
        }

        function trace(index: number, delay: number, duration: number) {
            const mark = parts[index];
            mark.animate(
                [
                    {
                        opacity: 0,
                        stroke: '#00835e',
                        strokeWidth: 2.3,
                        strokeDasharray: '0 24',
                    },
                    {
                        opacity: 1,
                        stroke: '#00835e',
                        strokeWidth: 1.8,
                        strokeDasharray: '24 0',
                        offset: 0.6,
                    },
                    {
                        opacity: 1,
                        stroke: mark.getAttribute('stroke') ?? '#333',
                        strokeWidth: Number(
                            mark.getAttribute('stroke-width') ?? 0.85,
                        ),
                        strokeDasharray: '24 0',
                    },
                ],
                { duration, delay, fill: 'backwards', easing: 'ease-out' },
            );
        }
        circles.forEach((index) => trace(index, 240, 520));
        squares.forEach((index, n) => trace(index, 550 + n * 32, 330));
    }
}
