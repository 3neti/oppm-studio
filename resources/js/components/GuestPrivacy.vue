<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ShieldCheck, Trash2, X } from '@lucide/vue';
import { nextTick, onMounted, ref } from 'vue';
import { draftState } from '@/lib/guestDraft';
import { home } from '@/routes';
import { clearGuestData } from '@/routes/studio';

defineProps<{ landing?: boolean; disabled?: boolean }>();
const emit = defineEmits<{ changed: [] }>();
const page = usePage<{
    sessionMinutes: number;
    privacyOperator: string | null;
    privacyEmail: string | null;
}>();
const dialog = ref<HTMLDialogElement>();
const cancel = ref<HTMLButtonElement>();
const confirming = ref(false);
const busy = ref(false);
const paused = ref<boolean>();
const unavailable = ref(false);
const problem = ref('');
const result = ref('');

async function read() {
    try {
        paused.value = (await draftState({ action: 'read' })).paused;
        unavailable.value = false;
    } catch {
        unavailable.value = true;
    }
}

onMounted(() => {
    void read();

    try {
        result.value = sessionStorage.getItem('studio.clearResult') ?? '';
        sessionStorage.removeItem('studio.clearResult');
    } catch {
        // Browser storage can be disabled independently of session cookies.
    }
});

function open() {
    confirming.value = false;
    problem.value = '';
    result.value = '';
    void read();
    dialog.value?.showModal();
}

async function toggle() {
    busy.value = true;

    try {
        paused.value = (
            await draftState({ action: 'toggle', paused: !paused.value })
        ).paused;
        emit('changed');
    } catch {
        unavailable.value = true;
    } finally {
        busy.value = false;
    }
}

async function confirmClear() {
    confirming.value = true;
    await nextTick();
    cancel.value?.focus();
}

async function clear() {
    busy.value = true;
    problem.value = '';

    try {
        const token = document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.slice(11);
        const response = await fetch(clearGuestData.url(), {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
            },
        });

        if (response.status !== 204) {
            throw new Error();
        }
    } catch {
        problem.value =
            'Could not confirm session removal. Reload and try again. Your browser copy has not been removed.';
        busy.value = false;

        return;
    }

    let message =
        'Guest session ended. Browser draft cleared. Autosave is off.';

    try {
        await draftState({ action: 'clear' });
    } catch {
        message =
            'Session ended. Browser deletion could not be confirmed. Clear site data in browser settings before leaving.';
    }

    try {
        localStorage.setItem('studio.clearTime', String(Date.now()));
    } catch {
        message += ' Close other Studio tabs on this device.';
    }

    try {
        sessionStorage.setItem('studio.clearResult', message);
    } catch {
        window.alert(message);
    }

    router.clearHistory();
    window.location.replace(home.url());
}
</script>
<template>
    <div
        :class="
            landing
                ? 'flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 px-4 py-2 text-xs text-slate-700'
                : 'contents'
        "
    >
        <p v-if="landing" class="min-w-36 flex-1 leading-5">
            {{
                unavailable
                    ? 'Browser storage unavailable. Export YAML to keep your work.'
                    : paused
                      ? 'Autosave is off. Export YAML to keep your work.'
                      : 'Your first edit autosaves one plan in this browser. On a shared device, turn it off first.'
            }}
        </p>
        <button
            type="button"
            class="inline-flex min-h-9 items-center gap-1.5 font-semibold text-teal-800 hover:underline"
            :disabled="disabled"
            @click="open"
        >
            <ShieldCheck :size="16" />Privacy
        </button>
        <p
            v-if="result"
            role="status"
            class="w-full rounded-lg bg-teal-50 p-3 text-sm font-semibold text-teal-900"
        >
            {{ result }}
        </p>
        <Teleport to="body">
            <dialog
                ref="dialog"
                aria-labelledby="privacy-heading"
                class="m-auto max-h-[90dvh] w-[540px] max-w-[94vw] overflow-y-auto rounded-2xl bg-white text-sm leading-5 text-slate-700 shadow-xl backdrop:bg-slate-950/45"
                @keydown.stop
                @cancel="busy && $event.preventDefault()"
            >
                <div
                    class="sticky top-0 flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-5 py-3"
                >
                    <h2
                        id="privacy-heading"
                        class="text-xl font-bold text-slate-900"
                    >
                        {{ confirming ? 'Clear my data?' : 'Privacy and data' }}
                    </h2>
                    <button
                        type="button"
                        class="grid size-10 cursor-pointer place-items-center rounded-full hover:bg-slate-100"
                        aria-label="Close privacy"
                        :disabled="busy"
                        @click="dialog?.close()"
                    >
                        <X :size="20" />
                    </button>
                </div>
                <div v-if="confirming" class="space-y-4 p-5">
                    <p>
                        This ends your guest session, including undo and redo
                        history, deletes the saved plan in this browser profile
                        and turns off autosave. The saved plan may differ from
                        the one open now.
                    </p>
                    <p class="rounded-lg bg-amber-50 p-3 text-amber-950">
                        This cannot be undone. Cancel and export YAML first if
                        you want to keep an editable copy.
                    </p>
                    <p>
                        Downloaded files, copies on other devices and
                        information you shared with other services will remain.
                    </p>
                    <p v-if="problem" role="alert" class="text-red-800">
                        {{ problem }}
                    </p>
                    <div class="flex flex-wrap justify-end gap-3">
                        <button
                            ref="cancel"
                            class="cursor-pointer rounded-lg border border-slate-300 px-4 py-3 font-semibold"
                            :disabled="busy"
                            @click="dialog?.close()"
                        >
                            Cancel
                        </button>
                        <button
                            class="cursor-pointer rounded-lg bg-red-700 px-4 py-3 font-semibold text-white"
                            :disabled="busy"
                            @click="clear"
                        >
                            {{ busy ? 'Clearing…' : 'Clear my data' }}
                        </button>
                    </div>
                </div>
                <div v-else class="space-y-4 p-5">
                    <div
                        class="space-y-2 rounded-xl bg-teal-50 p-4 text-teal-950"
                    >
                        <label
                            class="flex cursor-pointer items-center gap-2 font-bold"
                            ><input
                                class="size-5 accent-teal-800"
                                type="checkbox"
                                :checked="paused === false && !unavailable"
                                :disabled="
                                    busy || unavailable || paused === undefined
                                "
                                @change="toggle"
                            />Autosave on this browser</label
                        >
                        <p>
                            {{
                                unavailable
                                    ? 'Storage unavailable. Export YAML before leaving.'
                                    : paused
                                      ? 'Off. Turning this off keeps any existing draft.'
                                      : 'Your first applied edit or personalized plan starts autosave. Exploring alone saves no local copy.'
                            }}
                        </p>
                        <p>
                            One encrypted draft stays until replaced, deleted or
                            removed by your browser. Anyone using this profile
                            can see its title, progress and save time and
                            restore it.
                        </p>
                    </div>
                    <section>
                        <h3 class="font-bold text-slate-900">Guest session</h3>
                        <p>
                            Studio processes edits, imports, previews and
                            exports on the server. Restoring a draft sends it
                            back to Studio. Our staging server is hosted by
                            Laravel Cloud in Singapore.
                        </p>
                        <p class="mt-2">
                            Access expires after
                            {{ page.props.sessionMinutes }} minutes of
                            inactivity. On staging, the first guest request
                            after each 15-minute cleanup interval checks for
                            expired session files. Files can remain while the
                            service is idle.
                        </p>
                    </section>
                    <section>
                        <h3 class="font-bold text-slate-900">What you share</h3>
                        <p>
                            Keep sensitive records out of plans. PDF and YAML
                            downloads are readable. Review copied prompts before
                            sending them to an AI provider. Clearing a plan does
                            not delete hosting logs.
                        </p>
                    </section>
                    <p
                        v-if="
                            page.props.privacyOperator ||
                            page.props.privacyEmail
                        "
                    >
                        {{ page.props.privacyOperator }}
                        <a
                            v-if="page.props.privacyEmail"
                            class="text-teal-800 underline"
                            :href="'mailto:' + page.props.privacyEmail"
                            >{{ page.props.privacyEmail }}</a
                        >
                    </p>
                    <button
                        class="flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-red-200 font-semibold text-red-800 hover:bg-red-50"
                        :disabled="busy"
                        @click="confirmClear"
                    >
                        <Trash2 :size="16" />Clear my data
                    </button>
                </div>
            </dialog>
        </Teleport>
    </div>
</template>
