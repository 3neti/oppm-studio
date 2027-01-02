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

// Review dates can put Risk B before Risk A in the forecast. Match the heading.
export function riskReveal(marks: Mark[], id: string) {
    const row = marks.find(
        (m) =>
            m.tag === 'text' &&
            m.text === id &&
            Number(m.attrs.x) >= 94 &&
            Number(m.attrs.x) < 108 &&
            Number(m.attrs.y) > 321 &&
            Number(m.attrs.y) < 381,
    );

    if (!row) {
        return null;
    }

    const summary = marks.find(
        (m) =>
            m.tag === 'text' &&
            m.text === 'Risk ' + id &&
            Number(m.attrs.y) > 529,
    );
    const groups = {
        row: [] as number[],
        impact: [] as number[],
        roles: [] as number[],
        summary: [] as number[],
    };
    marks.forEach(({ tag, attrs }, i) => {
        if (!['rect', 'text', 'circle'].includes(tag)) {
            return;
        }

        const x = Number(attrs.x ?? attrs.cx);
        const y =
            Number(attrs.y ?? attrs.cy) +
            (tag === 'rect' ? 7.5 : tag === 'circle' ? 2.6 : 0);

        if (Math.abs(y - Number(row.attrs.y)) < 0.05) {
            if (tag === 'circle' && x < 94) {
                groups.impact.push(i);
            } else if (x >= 621) {
                groups.roles.push(i);
            } else {
                groups.row.push(i);
            }
        } else if (
            summary &&
            x >= 94 &&
            Math.abs(y - Number(summary.attrs.y)) < 0.05
        ) {
            groups.summary.push(i);
        }
    });

    return groups;
}

export function animateRisk(
    svg: SVGSVGElement,
    groups: NonNullable<ReturnType<typeof riskReveal>>,
) {
    const reveal = (indices: number[], delay: number, pulse = false) => {
        for (const index of indices) {
            const node = svg.children[index];
            const frames: Keyframe[] = pulse
                ? [
                      { opacity: 0, transform: 'scale(.4)' },
                      { opacity: 1, transform: 'scale(1.75)', offset: 0.48 },
                      { opacity: 1, transform: 'scale(1)' },
                  ].map((frame) => ({
                      ...frame,
                      transformBox: 'fill-box',
                      transformOrigin: 'center',
                  }))
                : [
                      { opacity: 0, transform: 'translateX(-4px)' },
                      { opacity: 1, transform: 'translateX(0)' },
                  ];

            if (!pulse && node.tagName === 'rect') {
                frames.splice(1, 0, {
                    opacity: 1,
                    filter: 'saturate(1.8) brightness(.93)',
                    offset: 0.55,
                });
            }

            node.animate(frames, {
                duration: pulse ? 650 : 520,
                delay,
                easing: 'ease-out',
                fill: 'backwards',
            });
        }
    };
    reveal(groups.row, 0);
    reveal(groups.impact, 400, true);
    reveal(groups.roles, 900);
    reveal(groups.summary, 1450);
}

export function dayZeroReview(plan: {
    goal: string;
    days: number;
    measure: string;
    target: number;
    baseline: number;
    tasks: {
        title: string;
        start: number;
        end: number;
        lead?: string;
        owner: number;
    }[];
    names: string[];
    risks: { title: string; day: number }[];
    forecast: string;
}) {
    const { days, measure, target, baseline, tasks, names } = plan;
    const remaining = Math.max(0, target - baseline);
    const duration = days + (days === 1 ? ' day' : ' days');
    const daily = tasks.every((t) => t.lead && t.start === 1 && t.end === days);
    const work =
        tasks.length +
        (daily ? ' daily commitment' : ' scheduled task') +
        (tasks.length === 1 ? '' : 's');
    const unit = / sold$/i.test(measure)
        ? measure.replace(/ sold$/i, '').toLowerCase()
        : 'units';
    const balance = remaining
        ? remaining + ' ' + unit + ' to go'
        : 'Target reached';
    const next = [...plan.risks].sort((a, b) => a.day - b.day)[0];
    const owners = [...new Set(tasks.map((t) => names[t.owner]))].filter(
        (name) => name !== names[0],
    );
    const scenes = [
        { title: 'Your goal', detail: plan.goal, box: [94, 64, 620, 17] },
        {
            title: 'Scoreboard',
            detail:
                measure +
                ' · ' +
                baseline +
                ' of ' +
                target +
                '. ' +
                balance +
                '.',
            box: [351, 461, 363, 67],
        },
        {
            title: 'Scheduled work',
            detail:
                tasks.length <= 2
                    ? tasks.map((t) => t.title).join(' · ')
                    : work + ' over ' + duration + '.',
            box: [94, 86, 526, 224],
        },
        {
            title: 'Accountability',
            detail:
                names[0] +
                ' is accountable.' +
                (owners.length
                    ? ' Responsible for the work: ' + owners.join(', ') + '.'
                    : ''),
            box: [621, 86, 93, 373],
        },
        ...(next
            ? [
                  {
                      title: 'Risks',
                      detail:
                          'First review on Day ' +
                          next.day +
                          ' · ' +
                          next.title,
                      box: [37, 312, 677, 68],
                  },
              ]
            : []),
        {
            title: 'Summary & Forecast',
            detail:
                plan.forecast.trim() ||
                'Day 0 · 0 of ' + tasks.length + ' tasks complete.',
            box: [94, 529, 620, 40],
        },
    ];

    return { scenes, summary: [duration, work, balance].join('. ') + '.' };
}
