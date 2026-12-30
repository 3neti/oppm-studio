<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { HardDrive } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { restoreDraft } from '@/routes/studio';

type Stats = { tasks: number; complete: number; squares: number };
type Copy = { snapshot: string; revision: string; stats: Stats; time: number };
const props = defineProps<{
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
const key = 'task7-day3';

async function access(action: 'read' | 'save' | 'delete') {
    if (busy.value) {
        return;
    }

    busy.value = true;
    error.value = '';

    try {
        const db = await new Promise<IDBDatabase>((resolve, reject) => {
            const request = indexedDB.open('oppm-studio', 1);
            request.onupgradeneeded = () =>
                request.result.createObjectStore('drafts');
            request.onerror = () => reject(request.error);
            request.onsuccess = () => resolve(request.result);
        });

        try {
            saved.value = await new Promise<Copy | undefined>(
                (resolve, reject) => {
                    const tx = db.transaction(
                        'drafts',
                        action === 'read' ? 'readonly' : 'readwrite',
                    );
                    tx.onabort = () => reject(tx.error);
                    const store = tx.objectStore('drafts');
                    const read = store.get(key);
                    read.onsuccess = () => {
                        const existing: Copy | undefined = read.result;

                        if (
                            action !== 'read' &&
                            existing?.time !== saved.value?.time
                        ) {
                            saved.value = existing;
                            error.value =
                                'Another tab changed this draft. Review the latest copy and try again.';
                            tx.oncomplete = () => resolve(existing);

                            return;
                        }

                        if (action === 'save' && props.snapshot) {
                            const copy = {
                                snapshot: props.snapshot,
                                revision: props.revision,
                                stats: { ...props.current },
                                time: Date.now(),
                            };
                            store.put(copy, key);
                            tx.oncomplete = () => resolve(copy);
                        } else if (action === 'delete') {
                            store.delete(key);
                            tx.oncomplete = () => resolve(undefined);
                        } else {
                            tx.oncomplete = () => resolve(existing);
                        }
                    };
                },
            );
        } finally {
            db.close();
        }
    } catch {
        error.value =
            'Browser storage is unavailable. Check site permissions and free space, then reopen Local draft.';
    } finally {
        busy.value = false;
    }
}
onMounted(() => access('read'));
defineExpose({ open });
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
            'Delete the saved browser copy? Your session will stay open.',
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
        { snapshot: saved.value.snapshot },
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
            :disabled="disabled || busy"
            @click="open"
        >
            <HardDrive :size="15" />Local draft<span
                v-if="saved"
                class="rounded bg-teal-50 px-1.5"
                >{{ matches ? 'Saved' : 'Available' }}</span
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
                    :disabled="busy"
                    @click="modal?.close()"
                >
                    Close
                </button>
            </div>
            <p class="mt-2 text-slate-600">
                One encrypted copy stays in this browser. Restoring sends it to
                this Studio server. Reset affects only the session.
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
                    :disabled="busy || !snapshot || matches"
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
                    :disabled="busy || matches"
                    @click="restore"
                >
                    Restore draft
                </button>
                <button
                    v-if="saved"
                    class="ml-auto text-red-800"
                    :disabled="busy"
                    @click="remove"
                >
                    Delete copy
                </button>
            </div>
        </dialog>
    </div>
</template>
