<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ArrowRight, Download } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { guestDraft } from '@/lib/guestDraft';
import type { Copy, Stats } from '@/lib/guestDraft';
import { studio } from '@/routes';
import { pdf, restoreDraft, savedPdf } from '@/routes/studio';

type Plan = {
    project: string;
    revision: string;
    stats: Stats;
    budget?: string | null;
};
const props = defineProps<{ active: Plan | null; missing: boolean }>();
const saved = ref<Copy>();
const error = ref('');
const busy = ref(false);
const plans = computed(() => {
    const rows: (Plan & {
        local: boolean;
        time?: number;
        automatic?: boolean;
    })[] = [];
    const copy = saved.value;

    if (props.active) {
        rows.push({
            ...props.active,
            automatic:
                copy?.revision === props.active.revision && copy.automatic,
            local: false,
            time:
                copy?.revision === props.active.revision
                    ? copy.time
                    : undefined,
        });
    }

    if (copy && copy.revision !== props.active?.revision) {
        rows.push({
            ...copy,
            local: true,
            project: copy.project || 'Saved plan',
        });
    }

    return rows;
});
async function refresh() {
    try {
        const copy = await guestDraft();

        if (
            copy &&
            (!copy.snapshot ||
                !copy.stats?.tasks ||
                !copy.revision ||
                !Number.isFinite(copy.time))
        ) {
            throw new Error();
        }

        saved.value = copy;
    } catch {
        saved.value = undefined;
        error.value =
            'Could not read local drafts. Check storage permissions in this browser.';
    }
}
onMounted(() => {
    void refresh();
    window.addEventListener('focus', refresh);
});
onUnmounted(() => window.removeEventListener('focus', refresh));
async function useCopy(print: boolean) {
    const copy = saved.value;

    if (!copy || busy.value) {
        return;
    }

    if (
        !print &&
        props.active &&
        !window.confirm(
            'Replace the active session and its undo history with the saved copy? Export any unsaved changes first.',
        )
    ) {
        return;
    }

    busy.value = true;
    error.value = '';

    try {
        const latest = await guestDraft();

        if (latest?.revision !== copy.revision) {
            saved.value = latest;
            error.value =
                'The browser draft changed. Review the updated details and try again.';

            return;
        }

        if (!print) {
            await new Promise<void>((resolve) =>
                router.post(
                    restoreDraft.url(),
                    {
                        snapshot: copy.snapshot,
                        expectedRevision: props.active?.revision ?? 'none',
                    },
                    {
                        onError: (errors) => {
                            error.value =
                                errors.snapshot ||
                                errors.plan ||
                                'Could not restore this copy.';
                        },
                        onFinish: () => resolve(),
                    },
                ),
            );

            return;
        }

        const token = document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.slice(11);
        const response = await fetch(savedPdf.url(), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
            },
            body: JSON.stringify({ snapshot: copy.snapshot }),
        });

        if (
            !response.ok ||
            !response.headers.get('Content-Type')?.includes('application/pdf')
        ) {
            throw new Error();
        }

        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download =
            response.headers
                .get('Content-Disposition')
                ?.match(/filename="([^"]+)"/)?.[1] ?? 'saved-plan.pdf';
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 30000);
    } catch {
        error.value =
            'Could not open the saved copy. Refresh the page and try again.';
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <section
        v-if="plans.length || missing || error"
        aria-label="Your plans"
        class="mt-5 space-y-3"
    >
        <p
            v-if="missing && !active"
            role="status"
            class="text-sm text-amber-900"
        >
            No active plan.
            {{
                saved
                    ? 'Your browser copy is still available.'
                    : 'Start blank or choose an example to begin.'
            }}
        </p>
        <article
            v-for="plan in plans"
            :key="plan.revision"
            class="flex flex-col gap-4 rounded-2xl border border-[#bddcd2] bg-[#edf8f3] p-4 sm:flex-row sm:items-center sm:justify-between sm:px-6"
        >
            <div class="min-w-0">
                <p
                    class="text-xs font-semibold tracking-wider text-teal-800 uppercase"
                >
                    {{
                        plan.local
                            ? 'Saved in this browser'
                            : plan.time
                              ? 'Active session · Saved in this browser'
                              : 'Active session'
                    }}
                </p>
                <h2
                    class="my-1 text-xl font-semibold tracking-tight wrap-anywhere"
                >
                    {{ plan.project }}
                </h2>
                <div
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-[#385b53]"
                >
                    <span
                        class="h-1.5 w-20 overflow-hidden rounded-full bg-[#c8e3d9]"
                        aria-hidden="true"
                        ><span
                            class="block h-full rounded-full bg-teal-700"
                            :style="{
                                width:
                                    (100 * plan.stats.complete) /
                                        plan.stats.tasks +
                                    '%',
                            }"
                        ></span
                    ></span>
                    <span
                        >{{ plan.stats.complete }} of
                        {{ plan.stats.tasks }} tasks complete</span
                    >
                    <span v-if="plan.budget">Budget {{ plan.budget }}</span>
                    <span v-if="plan.time"
                        >{{ plan.automatic ? 'Autosaved' : 'Saved' }}
                        {{
                            new Date(plan.time).toLocaleString(undefined, {
                                dateStyle: 'medium',
                                timeStyle: 'short',
                            })
                        }}</span
                    >
                </div>
                <p v-if="plan.local" class="mt-2 text-xs text-[#526b67]">
                    Restoring or printing sends this copy to Studio.
                </p>
                <p v-else-if="!plan.time" class="mt-2 text-xs text-[#526b67]">
                    Open Local draft in Studio to review autosave and saved
                    copies.
                </p>
            </div>
            <div
                class="flex shrink-0 flex-wrap gap-2 text-sm font-semibold sm:flex-col lg:flex-row"
            >
                <template v-if="plan.local">
                    <button
                        class="primary"
                        :disabled="busy"
                        @click="useCopy(false)"
                    >
                        Restore draft <ArrowRight :size="16" />
                    </button>
                    <button :disabled="busy" @click="useCopy(true)">
                        <Download :size="15" />Download PDF
                    </button>
                </template>
                <template v-else>
                    <Link
                        class="primary"
                        :href="studio()"
                        :headers="{ 'X-Studio-Continue': '1' }"
                        >Continue working <ArrowRight :size="16"
                    /></Link>
                    <a
                        :href="
                            pdf.url({
                                query: { download: 1, revision: plan.revision },
                            })
                        "
                        ><Download :size="15" />Download PDF</a
                    >
                </template>
            </div>
        </article>
        <p v-if="error" role="alert" class="text-sm text-red-800">
            {{ error }}
        </p>
    </section>
</template>
<style scoped>
a,
button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 44px;
    padding: 0 12px;
    border-radius: 9px;
    background: white;
    color: #075c4c;
    border: 1px solid #bddcd2;
    cursor: pointer;
}
.primary {
    background: #096758;
    color: white;
    border-color: #096758;
}
a:hover,
button:hover {
    filter: brightness(0.94);
}
button:disabled {
    opacity: 0.55;
    cursor: wait;
}
@media (max-width: 520px) {
    a,
    button {
        flex: 1;
        padding: 0 6px;
        font-size: 13px;
        white-space: nowrap;
    }
}
</style>
