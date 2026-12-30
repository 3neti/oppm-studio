<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import StudioSetupEditor from '@/components/StudioSetupEditor.vue';

export type ForecastRow = {
    heading: string;
    text: string;
    live: string | null;
};
export type SetupForecast = {
    summary: Record<string, string>;
    manual: Record<string, string>;
};
defineProps<{ rows: ForecastRow[]; capacity: number }>();
const forecast = defineModel<SetupForecast>({ required: true });
const editing = defineModel<boolean>('editing', { required: true });
const selection = ref<ForecastRow>();
const label = ref('');
const note = ref('');
const input = ref<HTMLTextAreaElement>();
const progress = computed(() => selection.value?.heading === 'Progress');
const riskId = computed(() =>
    selection.value?.live ? selection.value.heading.slice(5) : '',
);
const invalid = computed(() => {
    if (!selection.value || riskId.value || progress.value) {
        return '';
    }

    const heading = label.value.trim();

    if (
        !/^[a-z][a-z0-9 &-]{0,11}$/i.test(heading) ||
        /^(progress$|startup$|risk )/i.test(heading)
    ) {
        return 'Choose a short heading beginning with a letter. Progress, Startup and Risk entries are reserved.';
    }

    if (
        Object.keys(forecast.value.summary).some(
            (key) =>
                key !== selection.value?.heading &&
                key.toLowerCase() === heading.toLowerCase(),
        )
    ) {
        return 'Choose a different heading.';
    }

    return '';
});
function add() {
    void open({ heading: '', text: '', live: null });
}
async function open(row: ForecastRow) {
    selection.value = row;
    label.value = row.heading;
    note.value = row.live
        ? (forecast.value.manual[riskId.value] ?? '')
        : (forecast.value.summary[row.heading] ?? '');
    editing.value = true;
    await nextTick();
    const form = input.value?.form;
    form?.scrollIntoView({ block: 'nearest' });
    (form?.querySelector('input') ?? input.value)?.focus({
        preventScroll: true,
    });
}
function close() {
    selection.value = undefined;
    editing.value = false;
}
function save(clear = false) {
    if (!selection.value || (!clear && invalid.value)) {
        return;
    }

    const value = clear ? '' : note.value.trim();
    const summary = { ...forecast.value.summary };
    const manual = { ...forecast.value.manual };

    if (riskId.value) {
        if (value) {
            manual[riskId.value] = value;
        } else {
            delete manual[riskId.value];
        }
    } else {
        delete summary[selection.value.heading];

        if (value) {
            summary[label.value.trim()] = value;
        }
    }

    forecast.value = { summary, manual };
    close();
}
</script>
<template>
    <g>
        <g
            v-for="(row, i) in rows"
            :key="row.heading"
            role="button"
            tabindex="0"
            :aria-label="'Edit forecast ' + row.heading"
            class="cursor-text fill-transparent hover:fill-teal-500/15 focus:fill-teal-500/15"
            @click="open(row)"
            @keydown.enter.prevent="open(row)"
            @keydown.space.prevent="open(row)"
        >
            <title>Edit {{ row.heading }} · {{ row.text }}</title>
            <rect
                x="93"
                :y="529.875 + 9.75 * i"
                width="622.5"
                height="9.75"
                :class="{
                    'stroke-teal-700': row.heading === selection?.heading,
                }"
            />
        </g>
        <g
            v-if="rows.length < capacity"
            role="button"
            aria-label="Add forecast note"
            tabindex="0"
            class="cursor-pointer fill-teal-50 hover:fill-teal-100 focus:fill-teal-100"
            :transform="'translate(94 ' + (529.875 + 9.75 * rows.length) + ')'"
            @click="add"
            @keydown.enter.prevent="add"
            @keydown.space.prevent="add"
        >
            <rect
                width="255"
                height="9.3"
                stroke="#0f766e"
                stroke-width=".55"
                stroke-dasharray="3 2"
            />
            <text x="5" y="7.5" font-size="7.5" font-weight="600" fill="#115e59"
                >+ Add forecast note</text
            >
        </g>
        <g v-if="selection">
            <rect
                x="31"
                y="41"
                width="690"
                height="533"
                fill="transparent"
                @click="close"
            />
            <StudioSetupEditor x="153" y="347" width="355" height="182">
                <form
                    class="rounded-md border border-teal-700 bg-white p-3 text-[9px] leading-tight whitespace-normal text-slate-800"
                    @submit.prevent="save()"
                    @keydown.esc.stop.prevent="close"
                >
                    <strong class="mb-2 block text-[11px] text-teal-900"
                        >{{ selection.heading || 'Add note' }} · Summary &amp;
                        Forecast</strong
                    >
                    <div
                        v-if="riskId"
                        class="mb-2 rounded bg-teal-50 p-2 text-teal-950"
                    >
                        <strong>Live commentary</strong>
                        <p>{{ selection.live }}</p>
                    </div>
                    <p v-else-if="progress" class="mb-2">
                        Task counts update automatically. Your note follows the
                        counts.
                    </p>
                    <label v-else
                        >Heading<input v-model="label" required maxlength="12"
                    /></label>
                    <label
                        >{{
                            riskId
                                ? 'Written override'
                                : progress
                                  ? 'Progress note'
                                  : 'Forecast note'
                        }}
                        <textarea
                            ref="input"
                            v-model="note"
                            rows="2"
                            :required="!progress"
                            :maxlength="progress ? 100 : 160"
                            :placeholder="
                                riskId
                                    ? 'Write a replacement or use live commentary.'
                                    : 'What should readers know?'
                            "
                            @keydown.enter.prevent="
                                input?.form?.requestSubmit()
                            "
                        />
                    </label>
                    <p
                        v-if="invalid && label"
                        role="alert"
                        class="text-red-700"
                    >
                        {{ invalid }}
                    </p>
                    <div class="mt-2 flex items-center justify-end gap-3">
                        <button
                            v-if="riskId"
                            type="button"
                            class="mr-auto font-medium text-teal-800"
                            @click="save(true)"
                        >
                            Use live commentary
                        </button>
                        <button
                            v-else-if="selection.heading && !progress"
                            type="button"
                            class="mr-auto text-red-700"
                            @click="save(true)"
                        >
                            Remove note
                        </button>
                        <button type="button" @click="close">Cancel</button>
                        <button
                            type="submit"
                            class="rounded bg-teal-800 px-3 py-1 font-semibold text-white disabled:opacity-50"
                            :disabled="
                                !!invalid ||
                                (!progress && !note.trim()) ||
                                /[{}\r\n]/.test(note)
                            "
                        >
                            {{ riskId ? 'Use written note' : 'Save note' }}
                        </button>
                    </div>
                </form>
            </StudioSetupEditor>
        </g>
    </g>
</template>
<style scoped>
@reference "../../css/app.css";
input,
textarea {
    @apply mt-0.5 mb-1.5 block w-full resize-none rounded border border-slate-300 px-1 py-0.5 text-[10px] focus:outline-teal-700;
}
</style>
