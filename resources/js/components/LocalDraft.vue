<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { HardDrive } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { draftState } from '@/lib/guestDraft';
import type { Copy, Stats } from '@/lib/guestDraft';
import { restoreDraft } from '@/routes/studio';

const props = defineProps<{
    autosaveFrom: string | null;
    project: string;
    snapshot: string | null;
    revision: string;
    baseline: Stats;
    current: Stats;
    disabled: boolean;
}>();
const emit = defineEmits<{ restored: [] }>();
const modal = ref<HTMLDialogElement>();
const saved = ref<Copy>();
const busy = ref(false);
const error = ref('');
const matches = computed(() => saved.value?.revision === props.revision);
const labels = {
    tasks: 'Tasks',
    complete: 'Completed tasks',
    squares: 'Filled squares',
};

const paused = ref(false);
const pending = ref(0);
const status = computed(() => {
    if (error.value) {
        return 'Save failed';
    }

    if (pending.value) {
        return 'Saving…';
    }

    if (paused.value) {
        return 'Autosave off';
    }

    if (matches.value) {
        return saved.value?.automatic ? 'Autosaved' : 'Saved';
    }

    if (saved.value) {
        return 'Autosave paused';
    }

    return 'Autosave on';
});
async function access(action: 'read' | 'auto' | 'save' | 'delete' | 'toggle') {
    const copy: Copy = {
        project: props.project,
        snapshot: props.snapshot ?? '',
        revision: props.revision,
        stats: { ...props.current },
        time: Date.now(),
        automatic: action === 'auto',
    };
    pending.value++;
    error.value = '';

    try {
        const change =
            action === 'auto' && props.autosaveFrom && copy.snapshot
                ? ({ action, copy, from: props.autosaveFrom } as const)
                : action === 'save' && copy.snapshot
                  ? ({ action, copy, expectedTime: saved.value?.time } as const)
                  : action === 'delete'
                    ? ({ action, expectedTime: saved.value?.time } as const)
                    : action === 'toggle'
                      ? ({ action, paused: !paused.value } as const)
                      : ({ action: 'read' } as const);
        const result = await draftState(change);
        saved.value = result.copy;
        paused.value = result.paused;
    } catch (e) {
        error.value =
            e instanceof Error && e.message.startsWith('Another tab')
                ? e.message
                : 'Browser storage is unavailable. Export YAML before leaving this page.';
    } finally {
        pending.value--;
    }
}
function sync() {
    void access(props.autosaveFrom ? 'auto' : 'read');
}
onMounted(sync);
watch(() => props.revision, sync);
async function toggle() {
    await access('toggle');

    if (!paused.value && !error.value && !saved.value && props.snapshot) {
        await access('save');
    }
}
defineExpose({ open, refresh: () => access('read') });
function open() {
    modal.value?.showModal();
    void access('read');
}
function save() {
    if (
        !saved.value ||
        window.confirm('Replace the saved browser copy with this session?')
    ) {
        void access('save');
    }
}
function remove() {
    if (
        window.confirm(
            'Delete the saved browser copy and turn off autosave in this browser? Your session will stay open.',
        )
    ) {
        void access('delete');
    }
}
function restore() {
    if (!saved.value || busy.value) {
        return;
    }

    if (
        !window.confirm(
            'Restore the saved copy and replace the session, including undo and redo history?',
        )
    ) {
        return;
    }

    busy.value = true;
    router.post(
        restoreDraft.url(),
        { snapshot: saved.value.snapshot, expectedRevision: props.revision },
        {
            preserveScroll: true,
            onSuccess: () => {
                emit('restored');
                modal.value?.close();
            },
            onError: (errors) => {
                error.value =
                    errors.snapshot || 'Could not restore the saved copy.';
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}
</script>
<template>
    <div class="shrink-0">
        <button
            class="flex items-center gap-1.5 font-medium text-teal-800 disabled:opacity-40"
            :disabled="disabled || busy || pending > 0"
            @click="open"
        >
            <HardDrive :size="15" />Local draft<span
                role="status"
                class="rounded bg-teal-50 px-1.5"
                :class="{
                    'bg-amber-50 text-amber-900':
                        error || paused || (saved && !matches),
                }"
                >{{ status }}</span
            >
        </button>
        <dialog
            ref="modal"
            aria-labelledby="draft-title"
            class="m-auto w-[460px] max-w-[94vw] rounded-xl p-6 text-sm text-slate-800 shadow-xl backdrop:bg-slate-950/30"
            @keydown.stop
            @cancel="busy && $event.preventDefault()"
        >
            <div class="flex items-center justify-between">
                <h2 id="draft-title" class="text-lg font-semibold">
                    Local draft
                </h2>
                <button
                    class="text-xs font-medium text-teal-800"
                    :disabled="busy || pending > 0"
                    @click="modal?.close()"
                >
                    Close
                </button>
            </div>
            <p class="mt-2 text-slate-600">
                This browser keeps one encrypted plan. Its title, progress and
                save time are visible here and on the home page. Restoring or
                printing sends the copy to Studio.
            </p>
            <label class="mt-4 flex items-center gap-2 font-semibold"
                ><input
                    type="checkbox"
                    :checked="!paused"
                    :disabled="busy || pending > 0"
                    @change="toggle"
                />Autosave applied changes in this browser</label
            >
            <p v-if="saved && !matches" class="mt-2 text-amber-900">
                The browser copy of {{ saved.project || 'your plan' }} differs
                from this session. Choose which copy to keep before autosave can
                continue.
            </p>
            <p v-else-if="!paused && !saved" class="mt-2 text-slate-600">
                Your first applied edit starts autosave. Browsing a demo alone
                saves nothing.
            </p>
            <table class="my-5 w-full text-right text-sm tabular-nums">
                <thead class="bg-slate-100 text-xs text-slate-600">
                    <tr>
                        <th class="p-2 text-left">Progress</th>
                        <th>Baseline</th>
                        <th class="text-teal-800">Session</th>
                        <th class="pr-2">Saved</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(label, k) in labels"
                        :key="k"
                        class="border-b border-slate-200"
                    >
                        <th class="p-2 text-left font-normal">{{ label }}</th>
                        <td>{{ baseline[k] }}</td>
                        <td class="font-semibold text-teal-800">
                            {{ current[k] }}
                        </td>
                        <td class="pr-2">{{ saved?.stats[k] ?? '—' }}</td>
                    </tr>
                </tbody>
            </table>
            <p role="status" class="text-xs text-slate-600">
                {{
                    saved
                        ? 'Saved ' + new Date(saved.time).toLocaleString()
                        : snapshot
                          ? 'No saved copy yet.'
                          : 'Apply an edit before saving.'
                }}
            </p>
            <p v-if="error" role="alert" class="mt-2 text-red-800">
                {{ error }}
            </p>
            <div
                class="mt-4 flex flex-wrap items-center gap-3 text-xs font-semibold"
            >
                <button
                    class="rounded-md bg-teal-800 px-3 py-2 text-white disabled:opacity-50"
                    :disabled="busy || pending > 0 || !snapshot || matches"
                    @click="save"
                >
                    {{
                        matches
                            ? 'Saved'
                            : saved
                              ? 'Replace saved copy'
                              : 'Save local draft'
                    }}
                </button>
                <button
                    v-if="saved"
                    class="text-teal-800 disabled:opacity-40"
                    :disabled="busy || pending > 0 || matches"
                    @click="restore"
                >
                    Restore draft
                </button>
                <button
                    v-if="saved"
                    class="ml-auto text-red-800"
                    :disabled="busy || pending > 0"
                    @click="remove"
                >
                    Delete copy
                </button>
            </div>
        </dialog>
    </div>
</template>
