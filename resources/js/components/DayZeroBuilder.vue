<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import { useEventListener, usePreferredReducedMotion } from '@vueuse/core';
import type { Ref } from 'vue';
import {
    onBeforeUnmount,
    onMounted,
    nextTick,
    toRef,
    computed,
    ref,
    shallowRef,
    watch,
} from 'vue';
import DayZeroLeads from '@/components/DayZeroLeads.vue';
import DayZeroRiskSuggestion from '@/components/DayZeroRiskSuggestion.vue';
import DayZeroScore from '@/components/DayZeroScore.vue';
import DayZeroTasks from '@/components/DayZeroTasks.vue';
import {
    dayZeroReview,
    animateRisk,
    riskReveal,
    animateTaskRows,
    openingSheet,
    revealStep,
    taskReveal,
} from '@/composables/dayZero';
import { openingForecast } from '@/composables/dayZeroForecast';
import { scoreDuration } from '@/composables/leadPace';
import { leadRisk } from '@/composables/leadRisks';
import type { SetupRisk } from '@/composables/leadRisks';
import { activityTitle } from '@/composables/leadTasks';
import type { SetupTask } from '@/composables/leadTasks';
import { wigSuggestion } from '@/composables/wigSuggestion';
import { createPlan, previewPlan } from '@/routes/studio';
type Elements = Parameters<typeof openingSheet>[0];
const props = defineProps<{
    focus: boolean;
    hasWork: boolean;
    initialGoal?: string;
    inline?: boolean;
}>();
const step = defineModel<number>({ required: true });
const chaptersNav = ref<HTMLElement>();
watch(
    step,
    () => {
        const nav = chaptersNav.value;
        const active = nav?.querySelector<HTMLElement>('[aria-current]');

        if (nav && active && nav.scrollWidth > nav.clientWidth) {
            nav.scrollLeft =
                active.getBoundingClientRect().left -
                nav.getBoundingClientRect().left +
                nav.scrollLeft -
                nav.clientWidth / 2 +
                active.offsetWidth / 2;
        }
    },
    { flush: 'post' },
);
const chapters = [
    'Goal',
    'Score',
    'Objectives',
    'Tasks',
    'Schedule',
    'People',
    'Risks',
    'Forecast',
    'Review',
];
const project = ref(''),
    leader = ref(''),
    goal = ref(props.initialGoal ?? ''),
    days = ref(30),
    measure = ref(''),
    target = ref<number>(),
    forecast = ref('');
const emit = defineEmits<{ goalChange: [goal: string] }>();
watch(goal, (value) => emit('goalChange', value));
const objectives = ref<{ label: string; target: string }[]>([]);
const task = () => ({ title: '', start: 1, end: 1, result: 0, owner: 0 });
const tasks = ref<SetupTask[]>([task()]);
const people = ref<string[]>([]);
const risks = ref<SetupRisk[]>([]);
const proposedRisks = computed(() =>
    tasks.value.flatMap((task) => {
        const risk = leadRisk(task, days.value);

        return risk
            ? [
                  {
                      prompt:
                          'What could stop ' +
                          (names.value[task.owner] || 'the team') +
                          '?',
                      hint: task.title,
                      risk,
                  },
              ]
            : [];
    }),
);
const names = computed(() => [leader.value || 'Project lead', ...people.value]);
const results = computed(() =>
    objectives.value.length
        ? objectives.value.map((o, i) => o.label || 'Objective ' + (i + 1))
        : [measure.value || 'Main goal'],
);
const guided = ref(true);
const index = ref(0);
const baseline = ref(0);
const leads = ref<{ label: string; daily: number }[]>([]);
// Keep untouched suggestions aligned without overwriting a custom title or schedule.
watch(
    () => ({ days: days.value, leads: leads.value.map((l) => ({ ...l })) }),
    (now, prior) => {
        for (const row of tasks.value) {
            if (!row.lead) {
                continue;
            }

            const before = prior.leads.find(
                (l) => l.label.trim().toLowerCase() === row.lead,
            );
            const after = now.leads.find(
                (l) => l.label.trim().toLowerCase() === row.lead,
            );

            if (!after) {
                delete row.lead;
                continue;
            }

            if (before && row.title === activityTitle(before)) {
                row.title = activityTitle(after);
            }

            if (
                row.start === 1 &&
                row.end === prior.days &&
                now.days >= 1 &&
                now.days <= 36
            ) {
                row.end = now.days;
            }
        }
    },
);
const scenario = ref<number>();
const outlook = computed(() =>
    openingForecast(
        measure.value,
        baseline.value,
        target.value ?? 0,
        days.value,
        tasks.value,
        scenario.value,
    ),
);
const leadQuestion = { prompt: 'What can you do each day?', activities: true };
const suggestion = computed(() => wigSuggestion(goal.value));
const acceptedGoal = ref('');
const recognized = computed(() => {
    const value = suggestion.value;

    return acceptedGoal.value === goal.value &&
        value &&
        value.days === days.value &&
        value.target === target.value &&
        value.measure === measure.value
        ? value
        : null;
});
const proposing = computed(
    () => step.value === 1 && index.value === 0 && suggestion.value,
);
const questionForm = ref<HTMLFormElement>();
type Question = {
    prompt: string;
    hint?: string;
    field?: Ref<string> | Ref<number | undefined>;
    limit?: number;
    min?: number;
    options?: string[];
    add?: () => void;
    activities?: boolean;
    suggestions?: boolean;
    risk?: SetupRisk;
    optional?: boolean;
};
function textQuestion(
    prompt: string,
    field: Ref<string>,
    limit: number,
    hint?: string,
): Question {
    return { prompt, field, limit, hint };
}
function countQuestion(
    prompt: string,
    field: Ref<number | undefined>,
    min: number,
    limit: number,
    hint?: string,
): Question {
    return { prompt, field, min, limit, hint };
}
const questions = computed<Question[]>(() => {
    const unit = measure.value.trim() || 'units';

    switch (step.value) {
        case 1:
            return [
                textQuestion(
                    'What do you want to accomplish?',
                    goal,
                    180,
                    'Include a number and deadline. Try “I want to sell 100 shirts in 30 days.”',
                ),
                recognized.value
                    ? countQuestion(
                          recognized.value.question,
                          baseline,
                          0,
                          999999999,
                          recognized.value.summary +
                              ' Enter 0 if you’re just starting.',
                      )
                    : countQuestion(
                          'How many days do you have?',
                          days,
                          1,
                          36,
                          'Choose 1 to 36 days. Day 0 is for planning.',
                      ),
                ...(recognized.value ? [leadQuestion] : []),
                textQuestion(
                    'What should we call this project?',
                    project,
                    64,
                    'This name appears at the top of your sheet.',
                ),
                textQuestion(
                    'Who will lead ' +
                        (project.value.trim() || 'this project') +
                        '?',
                    leader,
                    24,
                    'The lead is accountable for the plan.',
                ),
            ];
        case 2:
            return [
                textQuestion(
                    'What will you count?',
                    measure,
                    18,
                    'Choose one measurable result, such as trees planted or orders paid.',
                ),
                countQuestion(
                    'How many do you have today?',
                    baseline,
                    0,
                    999999999,
                    unit + ' · Enter 0 if you’re starting from scratch.',
                ),
                countQuestion(
                    'How many by Day ' + days.value + '?',
                    target,
                    1,
                    999999999,
                    'You’re starting with ' +
                        baseline.value +
                        ' (' +
                        unit +
                        '). The target is the total you want to reach.',
                ),
                leadQuestion,
            ];
        case 3:
            return [
                ...objectives.value.flatMap((o, i) => [
                    textQuestion(
                        'What is objective ' + (i + 1) + '?',
                        toRef(o, 'label'),
                        24,
                    ),
                    textQuestion(
                        'How will you know you’ve achieved it?',
                        toRef(o, 'target'),
                        48,
                        o.label,
                    ),
                ]),
                {
                    prompt: objectives.value.length
                        ? 'Another objective?'
                        : 'Do you need supporting objectives?',
                    hint: objectives.value.length
                        ? 'Each objective gets its own column.'
                        : 'You can use ' +
                          unit +
                          ' as your only objective or break the goal into smaller outcomes.',
                    add:
                        objectives.value.length < 6
                            ? () =>
                                  objectives.value.push({
                                      label: '',
                                      target: '',
                                  })
                            : undefined,
                },
            ];
        case 4:
            return [
                ...(leads.value.length
                    ? [
                          {
                              prompt: 'Which daily activities belong on the plan?',
                              suggestions: true,
                          },
                      ]
                    : []),
                ...tasks.value.flatMap((t, i): Question[] =>
                    t.lead
                        ? []
                        : [
                              textQuestion(
                                  i
                                      ? 'What else needs doing?'
                                      : 'What’s the first task?',
                                  toRef(t, 'title'),
                                  100,
                                  'Start with a verb, like “Prepare the planting sites.”',
                              ),
                              ...(results.value.length > 1
                                  ? [
                                        {
                                            prompt: 'Which objective does this support?',
                                            field: toRef(t, 'result'),
                                            options: results.value,
                                            hint: t.title,
                                        },
                                    ]
                                  : []),
                          ],
                ),
                {
                    prompt: 'Add another task?',
                    hint: tasks.value.map((t) => t.title).join(' · '),
                    add:
                        tasks.value.length < 22
                            ? () => tasks.value.push(task())
                            : undefined,
                },
            ];
        case 5:
            return tasks.value.flatMap((t, i) => [
                countQuestion(
                    'When does this task start?',
                    toRef(t, 'start'),
                    1,
                    days.value,
                    (t.title || 'Task ' + (i + 1)) +
                        ' · Day 1 to ' +
                        days.value,
                ),
                countQuestion(
                    'When should it finish?',
                    toRef(t, 'end'),
                    t.start,
                    days.value,
                    (t.title || 'Task ' + (i + 1)) +
                        ' · Starts on Day ' +
                        t.start,
                ),
            ]);
        case 6:
            return [
                ...people.value.map((_, i) =>
                    textQuestion(
                        'Who else is on the team?',
                        toRef(people.value, i),
                        24,
                    ),
                ),
                {
                    prompt: 'Anyone else helping?',
                    hint: names.value.join(' · '),
                    add:
                        people.value.length < 7
                            ? () => people.value.push('')
                            : undefined,
                },
                ...tasks.value.map((t, i) => ({
                    prompt: 'Who will do this task?',
                    hint:
                        (t.title || 'Task ' + (i + 1)) +
                        ' · ' +
                        names.value[0] +
                        ' remains accountable.',
                    field: toRef(t, 'owner'),
                    options: names.value,
                })),
            ];
        case 7:
            return [
                ...proposedRisks.value,
                ...risks.value
                    .filter(
                        (r) =>
                            !proposedRisks.value.some(
                                (q) => q.risk.source === r.source,
                            ),
                    )
                    .flatMap((r): Question[] => [
                        textQuestion(
                            'What could get in the way?',
                            toRef(r, 'title'),
                            65,
                        ),
                        textQuestion(
                            'How will you respond?',
                            toRef(r, 'response'),
                            110,
                            r.title,
                        ),
                        countQuestion(
                            'On which day will you check?',
                            toRef(r, 'day'),
                            1,
                            days.value,
                            r.title,
                        ),
                        {
                            prompt: 'Who will check this risk?',
                            field: toRef(r, 'owner'),
                            options: names.value,
                            hint: r.title,
                        },
                        ...(results.value.length > 1
                            ? [
                                  {
                                      prompt: 'Which objective is at risk?',
                                      field: toRef(r, 'result'),
                                      options: results.value,
                                      hint: r.title,
                                  },
                              ]
                            : []),
                    ]),
                {
                    prompt: risks.value.length
                        ? 'Any other risks?'
                        : 'Is there a risk worth tracking?',
                    hint: 'You can come back to this later.',
                    add:
                        risks.value.length < 6
                            ? () =>
                                  risks.value.push({
                                      title: '',
                                      response: '',
                                      day: 1,
                                      owner: 0,
                                      result: 0,
                                  })
                            : undefined,
                },
            ];
        case 8:
            return [
                {
                    ...textQuestion(
                        outlook.value
                            ? 'What if we fall behind on Day ' +
                                  outlook.value.day +
                                  '?'
                            : 'What will you check at the first review?',
                        forecast,
                        160,
                        outlook.value
                            ? 'At a steady pace, aim for ' +
                                  outlook.value.checkpoint +
                                  ' by Day ' +
                                  outlook.value.day +
                                  '. Try a different result without changing the plan.'
                            : 'Optional. Write a short forecast for ' +
                                  (project.value || 'your project') +
                                  '.',
                    ),
                    optional: true,
                },
            ];
        default:
            return [];
    }
});
const current = computed(() => questions.value[index.value]);
const enteringScore = computed(() => Object.is(current.value?.field, baseline));
watch(
    [step, guided],
    () => {
        index.value = 0;
    },
    { flush: 'sync' },
);
watch(
    [step, index],
    () => {
        const nav = chaptersNav.value;

        if (nav && window.matchMedia('(max-width: 820px)').matches) {
            if (props.inline) {
                nav.closest('main')?.scrollIntoView({ block: 'start' });
            } else {
                nav.closest('dialog')?.scrollTo(0, 0);
            }
        }
    },
    { flush: 'post' },
);
function focusAnswer() {
    nextTick(() =>
        questionForm.value
            ?.querySelector<HTMLElement>('input,textarea,select,button')
            ?.focus({ preventScroll: true }),
    );
}
function advance() {
    if (!current.value) {
        return;
    }

    const q = current.value;

    if (
        typeof q.field?.value === 'string' &&
        !q.optional &&
        !q.field.value.trim()
    ) {
        return;
    }

    if (proposing.value) {
        const {
            measure: label,
            days: duration,
            target: count,
        } = proposing.value;
        measure.value = label;
        days.value = duration;
        target.value = count;
        acceptedGoal.value = goal.value;
    }

    if (step.value === 5 && index.value % 2 === 0) {
        const row = tasks.value[Math.floor(index.value / 2)];

        if (row.end < row.start) {
            row.end = row.start;
        }
    }

    if (
        step.value === 4 &&
        !q.suggestions &&
        index.value === questions.value.length - 1 &&
        tasks.value.every((t) => t.lead)
    ) {
        step.value = 7;
    } else if (index.value + 1 < questions.value.length) {
        index.value++;
    } else {
        step.value += step.value === 1 && recognized.value ? 2 : 1;
    }

    focusAnswer();
}
onMounted(() => {
    if (props.initialGoal) {
        advance();
    }
});
function addAnswer() {
    current.value?.add?.();
    focusAnswer();
}
async function back() {
    if (guided.value && index.value > 0) {
        index.value--;
    } else if (step.value > 1) {
        if (
            guided.value &&
            step.value === 7 &&
            tasks.value.every((t) => t.lead)
        ) {
            step.value = 4;
        } else {
            step.value -=
                guided.value && step.value === 3 && recognized.value ? 2 : 1;
        }

        if (guided.value) {
            await nextTick();
            index.value = Math.max(0, questions.value.length - 1);
        }
    }

    focusAnswer();
}

function assign(owner: number) {
    return owner ? { PL: 'A', ['P' + owner]: 'R' } : { PL: 'A/R' };
}
function remove(index: number, kind: 'owner' | 'result') {
    const rows = kind === 'owner' ? people.value : objectives.value;
    rows.splice(index, 1);
    const removed = index + Number(kind === 'owner');

    for (const row of [...tasks.value, ...risks.value]) {
        if (row[kind] === removed) {
            row[kind] = 0;
        } else if (row[kind] > removed) {
            row[kind]--;
        }
    }
}
const payload = computed(() => ({
    project: project.value.trim() || '—',
    leader: leader.value.trim() || '—',
    objective: goal.value.trim() || '—',
    days: days.value,
    baseline: baseline.value,
    leads: leads.value.map((l) => ({ ...l, label: l.label.trim() })),
    metric: measure.value.trim() || '—',
    target: target.value || 1,
    ...(objectives.value.length
        ? {
              objectives: objectives.value.map((o) => ({
                  label: o.label.trim() || '—',
                  target: o.target.trim() || '—',
              })),
          }
        : {}),
    roles: names.value.map((name, i) => ({
        code: i ? 'P' + i : 'PL',
        name: name.trim() || '—',
    })),
    tasks: tasks.value.map((t) => ({
        title: t.title.trim() || '—',
        start: t.start,
        end: t.end,
        key_results: ['G' + (t.result + 1)],
        raci: assign(t.owner),
    })),
    risks: risks.value.map((r, i) => ({
        id: String.fromCharCode(65 + i),
        title: r.title.trim() || '—',
        target_or_threshold: r.response.trim() || '—',
        review_day: r.day,
        status: 'pending',
        objective_impact: { ['G' + (r.result + 1)]: 'direct' },
        raci: assign(r.owner),
    })),
    forecast: {
        summary: forecast.value.trim()
            ? { Forecast: forecast.value.trim() }
            : {},
        manual: {},
    },
}));
const missing = computed(() => [
    !project.value.trim() ||
        !leader.value.trim() ||
        !goal.value.trim() ||
        !(days.value >= 1 && days.value <= 36),
    !Number.isInteger(baseline.value) ||
        baseline.value < 0 ||
        !measure.value.trim() ||
        !target.value ||
        target.value < 1,
    objectives.value.some((o) => !o.label.trim() || !o.target.trim()),
    tasks.value.some((t) => !t.title.trim()),
    tasks.value.some(
        (t) => !(t.start >= 1 && t.end >= t.start && t.end <= days.value),
    ),
    people.value.some((p) => !p.trim()),
    risks.value.some(
        (r) =>
            !r.title.trim() ||
            !r.response.trim() ||
            !(r.day >= 1 && r.day <= days.value),
    ),
    false,
]);
const sheet = shallowRef<Elements>([]);
const drawing = ref<SVGSVGElement>();
const reducedMotion = usePreferredReducedMotion();
let previousScore = 0;
let scoreStarted = 0;
watch(baseline, () => {
    scoreStarted = Date.now();
});
let previousRisks = new Map<SetupRisk, string>();
let previousTasks = new Map<SetupTask, string>();
function stopReveal() {
    drawing.value
        ?.getAnimations?.({ subtree: true })
        .forEach((animation) => animation.cancel());
}
useEventListener('beforeprint', stopReveal);
watch([step, reducedMotion], stopReveal);
watch(
    sheet,
    (marks) => {
        stopReveal();
        const oldScore = previousScore;
        previousScore = baseline.value;
        const chart = drawing.value;

        if (
            chart &&
            (enteringScore.value ||
                current.value?.activities ||
                step.value === 2) &&
            reducedMotion.value !== 'reduce' &&
            oldScore !== baseline.value &&
            baseline.value > 0 &&
            target.value
        ) {
            const index = marks.findIndex(
                ({ tag, attrs }) =>
                    tag === 'rect' &&
                    Number(attrs.x) === 432 &&
                    Number(attrs.y) > 469 &&
                    Number(attrs.y) < 485 &&
                    attrs.fill === '#4ee257',
            );
            const bar = chart.children[index];

            if (bar?.animate) {
                const from =
                    Math.min(1, oldScore / target.value) /
                    Math.min(1, baseline.value / target.value);
                const motion = bar.animate(
                    [
                        {
                            transform: 'scaleX(' + from + ')',
                            transformOrigin: '432px 0px',
                        },
                        {
                            transform: 'scaleX(1)',
                            transformOrigin: '432px 0px',
                        },
                    ],
                    {
                        duration: scoreDuration,
                        easing: 'cubic-bezier(0.333333,0.666667,0.666667,1)',
                    },
                );
                // The sheet arrives after the local counter has already started.
                motion.currentTime = Math.max(0, Date.now() - scoreStarted);
            }
        }

        const next = new Map<SetupTask, string>();
        const rows: number[] = [];
        tasks.value.forEach((task, i) => {
            if (!task.title.trim()) {
                return;
            }

            const signature = [
                task.start,
                task.end,
                task.result,
                task.owner,
            ].join('/');

            if (previousTasks.get(task) !== signature) {
                rows.push(i);
            }

            next.set(task, signature);
        });
        previousTasks = next;
        const svg = drawing.value;

        const nextRisks = new Map<SetupRisk, string>();
        risks.value.forEach((risk, i) => {
            if (!risk.title.trim()) {
                return;
            }

            const signature = [risk.owner, risk.result, risk.day].join('/');
            nextRisks.set(risk, signature);

            if (
                step.value !== 7 ||
                previousRisks.get(risk) === signature ||
                !svg?.getClientRects().length ||
                !svg.animate ||
                reducedMotion.value === 'reduce'
            ) {
                return;
            }

            const groups = riskReveal(marks, String.fromCharCode(65 + i));

            if (!groups) {
                return;
            }

            if (
                props.inline &&
                !previousRisks.has(risk) &&
                current.value?.risk &&
                svg.getBoundingClientRect().top < 0
            ) {
                svg.scrollIntoView({ block: 'start' });
            }

            animateRisk(svg, groups);
        });
        previousRisks = nextRisks;

        if (
            !svg ||
            !rows.length ||
            reducedMotion.value === 'reduce' ||
            ![4, 5, 6].includes(step.value) ||
            !svg.getClientRects().length ||
            typeof svg.animate !== 'function'
        ) {
            return;
        }

        const reveals = taskReveal(marks, rows);

        if (!reveals.length) {
            return;
        }

        if (
            props.inline &&
            step.value === 4 &&
            current.value?.suggestions &&
            svg.getBoundingClientRect().top < 0
        ) {
            svg.scrollIntoView({ block: 'start' });
        }

        animateTaskRows(svg, reveals);
    },
    { flush: 'post' },
);
const pending = ref(true),
    saving = ref(false),
    error = ref(''),
    retry = ref(0);
const preview = useHttp<typeof payload.value, { elements: Elements }>(
    payload.value,
);
watch(
    [payload, retry],
    ([data], _, cleanup) => {
        let active = true;
        pending.value = true;
        error.value = '';
        const timer = window.setTimeout(async () => {
            try {
                preview.transform(() => data);
                const response = await preview.post(previewPlan.url());

                if (active) {
                    // A valid preview request needs a task and target before the visitor supplies them.
                    const noWork = tasks.value.every(
                        (row) => !row.title.trim(),
                    );
                    const noScore = !target.value || !measure.value.trim();
                    sheet.value = openingSheet(response.elements).filter(
                        (item) => {
                            const region = revealStep(item);

                            if (
                                noScore &&
                                (region === 2 ||
                                    (region === 3 && !objectives.value.length))
                            ) {
                                return false;
                            }

                            if (
                                noWork &&
                                (region === 4 ||
                                    (region === 5 && item.tag === 'rect') ||
                                    (region === 6 &&
                                        Number(item.attrs.y) < 312))
                            ) {
                                return false;
                            }

                            return !(
                                noWork &&
                                item.text?.startsWith('0 of 1 tasks complete')
                            );
                        },
                    );
                }
            } catch {
                if (active) {
                    error.value =
                        Object.values(preview.errors)[0] ||
                        'Preview unavailable. Check your connection and try again.';
                }
            } finally {
                if (active) {
                    pending.value = false;
                }
            }
        }, 350);
        cleanup(() => {
            active = false;
            clearTimeout(timer);
            preview.cancel();
        });
    },
    { immediate: true },
);
const ready = computed(
    () =>
        !pending.value &&
        !error.value &&
        !missing.value.some(Boolean) &&
        sheet.value.length > 0,
);
const review = computed(() =>
    dayZeroReview({
        goal: goal.value,
        days: days.value,
        measure: measure.value,
        target: target.value ?? 0,
        baseline: baseline.value,
        tasks: tasks.value,
        names: names.value,
        risks: risks.value,
        forecast: forecast.value,
    }),
);
const sceneIndex = ref(-1);
const scene = computed(() => review.value.scenes[sceneIndex.value]);
let timer: ReturnType<typeof setTimeout> | undefined;
function finishReview() {
    clearTimeout(timer);
    sceneIndex.value = -1;
}
function playReview() {
    finishReview();

    if (!ready.value || step.value !== 9 || reducedMotion.value === 'reduce') {
        return;
    }

    const advanceScene = () => {
        if (sceneIndex.value + 1 >= review.value.scenes.length) {
            finishReview();

            return;
        }

        sceneIndex.value++;
        timer = setTimeout(advanceScene, 1800);
    };
    advanceScene();
}
watch([step, ready, reducedMotion], playReview, { flush: 'post' });
useEventListener('beforeprint', finishReview);
onBeforeUnmount(finishReview);
function create() {
    if (!ready.value || saving.value) {
        return;
    }

    if (
        props.hasWork &&
        !window.confirm(
            'Replace the active Studio plan and clear its undo history? Cancel to keep editing here.',
        )
    ) {
        return;
    }

    finishReview();
    saving.value = true;
    router.post(createPlan.url(), payload.value, {
        onError: (errors) => {
            error.value = Object.values(errors)[0];
        },
        onFinish: () => {
            saving.value = false;
        },
    });
}
function printPlan() {
    if (ready.value) {
        finishReview();
        window.print();
    }
}
const view = computed(() =>
    props.focus
        ? [
              '',
              '90 40 631 90',
              '341 437 380 135',
              '31 353 264 219',
              guided.value && current.value?.suggestions
                  ? '34 84 684 241'
                  : '31 82 347 234',
              '94 79 533 379',
              '595 80 126 390',
              '31 299 690 273',
              '88 481 633 91',
          ][
              guided.value &&
              step.value === 1 &&
              (index.value === 1 || current.value?.activities) &&
              recognized.value
                  ? 2
                  : step.value
          ] || '31 41 690 531'
        : '31 41 690 531',
);
</script>
<template>
    <div class="builder" :class="{ inlinePlan: inline }">
        <nav aria-label="Plan sections" ref="chaptersNav">
            <button
                class="mr-auto"
                :aria-pressed="guided"
                @click="guided = !guided"
            >
                {{ guided ? 'Use form' : 'Guide me' }}
            </button>
            <button
                v-for="(chapter, i) in chapters"
                :key="chapter"
                :aria-current="step === i + 1 ? 'step' : undefined"
                @click="step = i + 1"
            >
                {{ i + 1 }} {{ chapter }}
            </button>
        </nav>
        <div class="workspace">
            <section class="sheet">
                <svg
                    ref="drawing"
                    :viewBox="view"
                    role="img"
                    aria-label="Your Day 0 plan"
                    style="
                        white-space: pre;
                        font-kerning: none;
                        text-rendering: geometricPrecision;
                    "
                >
                    <component
                        v-for="(item, index) in sheet"
                        :key="index"
                        :is="item.tag"
                        v-bind="item.attrs"
                    >
                        {{ item.text }}
                    </component>
                    <rect
                        v-if="scene"
                        :key="scene.title"
                        class="review-highlight"
                        aria-hidden="true"
                        :x="scene.box[0]"
                        :y="scene.box[1]"
                        :width="scene.box[2]"
                        :height="scene.box[3]"
                        rx="2"
                        fill="#13b981"
                        fill-opacity=".14"
                        stroke="#00805d"
                        stroke-width="2.5"
                    />
                </svg>
                <p role="status">
                    {{
                        pending
                            ? 'Updating preview…'
                            : error
                              ? 'Preview needs attention'
                              : ready
                                ? 'Day 0 · Ready to print'
                                : 'Draft · Missing fields use preview defaults'
                    }}
                </p>
            </section>
            <aside :key="step">
                <form
                    v-if="guided && current"
                    ref="questionForm"
                    :key="index"
                    class="guide grid gap-4"
                    @submit.prevent="advance"
                >
                    <p
                        class="text-xs font-bold tracking-widest text-teal-800 uppercase"
                    >
                        {{ chapters[step - 1] }} · {{ index + 1 }} of
                        {{ questions.length }}
                    </p>
                    <h2 id="prompt" aria-live="polite">{{ current.prompt }}</h2>
                    <p v-if="current.hint" id="hint">{{ current.hint }}</p>
                    <DayZeroRiskSuggestion
                        v-if="current.risk"
                        v-model="risks"
                        :suggestion="current.risk"
                        :names="names"
                        :results="results"
                        :days="days"
                    />
                    <DayZeroTasks
                        v-if="current.suggestions"
                        v-model:tasks="tasks"
                        v-model:people="people"
                        :leads="leads"
                        :leader="leader"
                        :days="days"
                        :results="results"
                    />
                    <DayZeroLeads
                        v-if="current.activities"
                        v-model="leads"
                        :measure="measure"
                        :baseline="baseline"
                        :target="target"
                        :days="days"
                    />
                    <section
                        v-if="step === 8 && outlook"
                        class="grid gap-2 rounded-lg bg-emerald-50 p-3 text-sm"
                    >
                        <label
                            >Day {{ outlook.day }} total (what if?)<input
                                type="number"
                                v-model.number="scenario"
                                :placeholder="String(outlook.checkpoint)"
                        /></label>
                        <p
                            v-if="scenario != null && String(scenario) !== ''"
                            aria-live="polite"
                        >
                            <template v-if="!outlook.valid"
                                >Enter a whole number at least
                                {{ baseline }}.</template
                            >
                            <template v-else-if="outlook.gap > 0"
                                >{{ outlook.gap }} behind ·
                                {{ outlook.remaining }} in
                                {{ outlook.left }} days left. Aim for
                                {{ outlook.pace }} per day on average.</template
                            >
                            <template v-else>On or ahead of pace.</template>
                        </p>
                        <strong>Suggested forecast</strong>
                        <p>{{ outlook.draft }}</p>
                        <button type="button" @click="forecast = outlook.draft">
                            {{
                                forecast
                                    ? 'Replace forecast'
                                    : 'Use this forecast'
                            }}
                        </button>
                    </section>
                    <label v-if="step === 8 && outlook"
                        >Opening forecast<textarea
                            v-model="forecast"
                            maxlength="160"
                            rows="4"
                            placeholder="Use the suggestion or write your own."
                        />
                    </label>
                    <template v-else-if="current.field">
                        <select
                            v-if="current.options"
                            aria-labelledby="prompt"
                            v-model="current.field.value"
                        >
                            <option
                                v-for="(option, i) in current.options"
                                :key="i"
                                :value="i"
                            >
                                {{ option }}
                            </option>
                        </select>
                        <input
                            v-else-if="current.min !== undefined"
                            type="number"
                            aria-labelledby="prompt"
                            aria-describedby="hint"
                            v-model.number="current.field.value"
                            :min="current.min"
                            :max="current.limit"
                            required
                        />
                        <textarea
                            v-else-if="
                                (step === 1 && index === 0) || step === 8
                            "
                            aria-labelledby="prompt"
                            aria-describedby="hint"
                            v-model="current.field.value"
                            :maxlength="current.limit"
                            :required="!current.optional"
                        />
                        <input
                            v-else
                            aria-labelledby="prompt"
                            aria-describedby="hint"
                            v-model="current.field.value"
                            :maxlength="current.limit"
                            :required="!current.optional"
                        />
                    </template>
                    <DayZeroScore
                        v-if="enteringScore && target"
                        :measure="measure"
                        :baseline="baseline"
                        :target="target"
                        :days="days"
                    />
                    <section
                        v-if="proposing"
                        class="rounded-xl bg-teal-50 p-3 text-teal-950"
                        aria-live="polite"
                    >
                        <strong>Suggested scoreboard</strong>
                        <dl class="mt-2 grid grid-cols-2 gap-1">
                            <dt>Measure</dt>
                            <dd>{{ proposing.measure }}</dd>
                            <dt>Target</dt>
                            <dd>
                                {{ proposing.target.toLocaleString('en-US') }}
                            </dd>
                            <dt>Duration</dt>
                            <dd>
                                {{ proposing.days }}
                                {{ proposing.days === 1 ? 'day' : 'days' }}
                            </dd>
                        </dl>
                        <p
                            v-if="
                                !recognized &&
                                (measure || target || days !== 30)
                            "
                            class="mt-2 text-xs"
                        >
                            Using these details replaces the current measure,
                            target and duration.
                        </p>
                    </section>
                    <button
                        v-if="proposing"
                        type="button"
                        @click="
                            acceptedGoal = '';
                            index = 1;
                            focusAnswer();
                        "
                    >
                        Enter details separately
                    </button>
                    <button v-if="current.add" type="button" @click="addAnswer">
                        + Add
                        {{
                            [
                                '',
                                '',
                                '',
                                'objective',
                                'task',
                                '',
                                'person',
                                'risk',
                            ][step]
                        }}
                    </button>
                    <button
                        class="primary"
                        type="submit"
                        :disabled="
                            !!current.field &&
                            !current.optional &&
                            String(current.field.value ?? '').trim() === ''
                        "
                    >
                        {{
                            current.risk &&
                            !risks.some(
                                (r) => r.source === current?.risk?.source,
                            )
                                ? 'Skip suggestion'
                                : proposing
                                  ? 'Use these details'
                                  : step === 8
                                    ? 'Review my plan'
                                    : current.add
                                      ? 'Continue'
                                      : 'Next →'
                        }}
                    </button>
                </form>
                <template v-else
                    ><h2 v-if="step !== 9 || !ready">
                        {{ chapters[step - 1] }}
                    </h2>
                    <template v-if="step === 1">
                        <label
                            >Wildly important goal<textarea
                                v-model="goal"
                                maxlength="180"
                                placeholder="From what, to what, by when?"
                            />
                        </label>
                        <label
                            >Project name<input
                                v-model="project"
                                maxlength="64"
                        /></label>
                        <label
                            >Project leader<input
                                v-model="leader"
                                maxlength="24"
                        /></label>
                        <label
                            >Duration in days<input
                                v-model.number="days"
                                type="number"
                                min="1"
                                max="36"
                        /></label>
                    </template>
                    <template v-else-if="step === 2">
                        <p>Choose one result to track.</p>
                        <label
                            >Measure<input
                                v-model="measure"
                                maxlength="18"
                                placeholder="Trees planted"
                        /></label>
                        <label
                            >Starting value<input
                                v-model.number="baseline"
                                type="number"
                                min="0"
                                max="999999999"
                        /></label>
                        <label
                            >Target<input
                                v-model.number="target"
                                type="number"
                                min="1"
                                max="999999999"
                        /></label>
                        <DayZeroLeads
                            v-model="leads"
                            :measure="measure"
                            :baseline="baseline"
                            :target="target"
                            :days="days"
                        />
                    </template>
                    <template v-else-if="step === 3">
                        <p>
                            Your measure doubles as the objective unless you add
                            supporting objectives.
                        </p>
                        <fieldset v-for="(o, i) in objectives" :key="i">
                            <label
                                >Objective {{ i + 1
                                }}<input v-model="o.label" maxlength="24"
                            /></label>
                            <label
                                >Success criterion<input
                                    v-model="o.target"
                                    maxlength="48"
                            /></label>
                            <button @click="remove(i, 'result')">
                                Remove objective
                            </button>
                        </fieldset>
                        <button
                            :disabled="objectives.length >= 6"
                            @click="objectives.push({ label: '', target: '' })"
                        >
                            + Add objective
                        </button>
                    </template>
                    <template v-else-if="step === 4">
                        <DayZeroTasks
                            v-if="leads.length"
                            v-model:tasks="tasks"
                            v-model:people="people"
                            :leads="leads"
                            :leader="leader"
                            :days="days"
                            :results="results"
                        />
                        <fieldset v-for="(t, i) in tasks" :key="i">
                            <label
                                >Task {{ i + 1
                                }}<input v-model="t.title" maxlength="100"
                            /></label>
                            <label v-if="results.length > 1"
                                >Supports<select v-model="t.result">
                                    <option
                                        v-for="(name, j) in results"
                                        :key="j"
                                        :value="j"
                                    >
                                        {{ name }}
                                    </option>
                                </select></label
                            >
                            <button
                                v-if="tasks.length > 1"
                                @click="tasks.splice(i, 1)"
                            >
                                Remove task
                            </button>
                        </fieldset>
                        <button
                            :disabled="tasks.length >= 22"
                            @click="tasks.push(task())"
                        >
                            + Add task
                        </button>
                    </template>
                    <template v-else-if="step === 5">
                        <p>
                            Schedule work between Day 1 and Day {{ days }}. All
                            squares stay open.
                        </p>
                        <fieldset v-for="(t, i) in tasks" :key="i">
                            <strong>{{ t.title || 'Task ' + (i + 1) }}</strong>
                            <div class="grid grid-cols-2 gap-2">
                                <label
                                    >Start day<input
                                        v-model.number="t.start"
                                        type="number"
                                        min="1"
                                        :max="days"
                                /></label>
                                <label
                                    >End day<input
                                        v-model.number="t.end"
                                        type="number"
                                        :min="t.start"
                                        :max="days"
                                /></label>
                            </div>
                        </fieldset>
                    </template>
                    <template v-else-if="step === 6">
                        <p>
                            The leader stays accountable. Choose who does each
                            task.
                        </p>
                        <fieldset v-for="(_, i) in people" :key="i">
                            <label
                                >Team member {{ i + 1
                                }}<input v-model="people[i]" maxlength="24"
                            /></label>
                            <button @click="remove(i, 'owner')">
                                Remove person
                            </button>
                        </fieldset>
                        <button
                            :disabled="people.length >= 7"
                            @click="people.push('')"
                        >
                            + Add person
                        </button>
                        <label v-for="(t, i) in tasks" :key="i"
                            >{{ t.title || 'Task ' + (i + 1)
                            }}<select v-model="t.owner">
                                <option
                                    v-for="(name, j) in names"
                                    :key="j"
                                    :value="j"
                                >
                                    {{ name }}
                                </option>
                            </select></label
                        >
                    </template>
                    <template v-else-if="step === 7">
                        <p>
                            What could stop the team? Add a risk and a response,
                            or continue.
                        </p>
                        <fieldset v-for="(r, i) in risks" :key="i">
                            <label
                                >Risk {{ i + 1
                                }}<input v-model="r.title" maxlength="65"
                            /></label>
                            <label
                                >Response<input
                                    v-model="r.response"
                                    maxlength="110"
                            /></label>
                            <label
                                >Review day<input
                                    v-model.number="r.day"
                                    type="number"
                                    min="1"
                                    :max="days"
                            /></label>
                            <label
                                >Responsible<select v-model="r.owner">
                                    <option
                                        v-for="(name, j) in names"
                                        :key="j"
                                        :value="j"
                                    >
                                        {{ name }}
                                    </option>
                                </select></label
                            >
                            <label
                                >Affected objective<select v-model="r.result">
                                    <option
                                        v-for="(name, j) in results"
                                        :key="j"
                                        :value="j"
                                    >
                                        {{ name }}
                                    </option>
                                </select></label
                            >
                            <button @click="risks.splice(i, 1)">
                                Remove risk
                            </button>
                        </fieldset>
                        <button
                            :disabled="risks.length >= 6"
                            @click="
                                risks.push({
                                    title: '',
                                    response: '',
                                    day: 1,
                                    owner: 0,
                                    result: 0,
                                })
                            "
                        >
                            + Add risk
                        </button>
                    </template>
                    <label v-else-if="step === 8"
                        >Opening forecast<textarea
                            v-model="forecast"
                            maxlength="160"
                            placeholder="What will you check at the first review?"
                        />
                    </label>
                    <template v-else>
                        <p v-if="missing.some(Boolean)">
                            Complete these sections before printing.
                        </p>
                        <template v-for="(incomplete, i) in missing" :key="i"
                            ><button v-if="incomplete" @click="step = i + 1">
                                Finish {{ chapters[i] }} →
                            </button></template
                        >
                        <section
                            v-if="ready"
                            class="rounded-xl bg-teal-950 p-5 text-white"
                        >
                            <p
                                class="mb-2 text-xs font-semibold tracking-widest text-teal-100 uppercase"
                            >
                                Day 0
                                {{
                                    scene
                                        ? ' · ' +
                                          (sceneIndex + 1) +
                                          ' of ' +
                                          review.scenes.length
                                        : ' · Review complete'
                                }}
                            </p>
                            <h2>{{ scene?.title ?? 'Your plan is ready.' }}</h2>
                            <p class="mt-2">
                                {{ scene?.detail ?? review.summary }}
                            </p>
                        </section>
                        <button
                            v-if="ready && reducedMotion !== 'reduce'"
                            @click="scene ? finishReview() : playReview()"
                        >
                            {{
                                scene ? 'Skip highlights' : 'Replay highlights'
                            }}
                        </button>
                        <button
                            :disabled="!ready"
                            class="primary"
                            @click="printPlan"
                        >
                            Print my plan
                        </button>
                        <button :disabled="!ready || saving" @click="create">
                            Start Day 1
                        </button>
                    </template>
                </template>
                <p v-if="error" role="alert">
                    {{ error }} <button @click="retry++">Retry</button>
                </p>
            </aside>
        </div>
        <footer>
            <button :disabled="step === 1 && index === 0" @click="back">
                Back</button
            ><span
                >Previewed on the server. Keep this page open until you print or
                start.</span
            ><button v-if="step < 9 && !guided" class="primary" @click="step++">
                Next
            </button>
        </footer>
    </div>
</template>
<style scoped>
.builder {
    font-size: 14px;
}
nav,
footer {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 8px 14px;
    flex-wrap: wrap;
}
footer {
    justify-content: space-between;
    font-size: 12px;
}
button {
    cursor: pointer;
    padding: 8px 12px;
    border-radius: 8px;
    font-weight: 600;
    background: #e3f2eb;
}
button:hover,
button[aria-current],
.primary {
    background: #006750;
    color: white;
}
button:disabled {
    opacity: 0.45;
    cursor: default;
}
.workspace {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 340px;
}
.sheet {
    display: grid;
    place-items: center;
    align-content: center;
    background: #dce8e3;
    padding: 14px;
    gap: 8px;
}
svg {
    background: white;
    width: 100%;
    height: min(62dvh, 720px);
    box-shadow: 0 3px 15px #103e361a;
}
aside {
    padding: 20px;
    max-height: 69dvh;
    overflow: auto;
    display: flex;
    flex-direction: column;
    gap: 14px;
    overflow-wrap: anywhere;
}
aside > * {
    flex-shrink: 0;
}
h2 {
    font:
        26px Georgia,
        serif;
}
label {
    display: block;
    font-weight: 600;
}
input,
select,
textarea {
    background: white;
    border: 1px solid #8aada3;
    border-radius: 6px;
    display: block;
    width: 100%;
    padding: 7px;
    margin-top: 4px;
    font-weight: 400;
}
textarea {
    min-height: 90px;
}
fieldset {
    border-bottom: 1px solid #cfdfd9;
    padding-bottom: 12px;
    display: grid;
    gap: 8px;
    min-width: 0;
}
[role='alert'] {
    color: #983708;
}
@media screen and (min-width: 821px) {
    .inlinePlan .workspace {
        grid-template-columns: minmax(320px, 29%) minmax(0, 1fr);
    }
    .inlinePlan aside {
        grid-area: 1/1;
    }
    .inlinePlan .sheet {
        grid-area: 1/2;
    }
}
@media (max-width: 820px) {
    nav {
        flex-wrap: nowrap;
        overflow-x: auto;
        white-space: nowrap;
        padding: 6px;
    }
    nav button {
        font-size: 12px;
        padding: 6px 9px;
    }
    input,
    select,
    textarea {
        font-size: 16px;
    }
    aside {
        padding: 14px;
    }
    .sheet {
        padding: 8px;
    }
    h2 {
        font-size: 22px;
    }

    .workspace {
        display: block;
    }
    svg {
        height: 32dvh;
    }
    aside {
        max-height: none;
    }
    footer span {
        width: 100%;
        order: 3;
    }
}
@media (prefers-reduced-motion: no-preference) {
    .review-highlight {
        animation: highlight-plan 1.8s ease-in-out both;
        pointer-events: none;
    }
    @keyframes highlight-plan {
        0%,
        100% {
            opacity: 0;
        }
        15%,
        85% {
            opacity: 1;
        }
    }
}
@media print {
    .review-highlight {
        display: none;
    }
    nav,
    aside,
    footer,
    .sheet p {
        display: none;
    }
    .workspace,
    .sheet {
        display: block;
        background: white;
        padding: 0;
    }
    svg {
        width: 240mm;
        height: auto;
        margin: auto;
        box-shadow: none;
    }
}
</style>
