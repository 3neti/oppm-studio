<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ShieldCheck, Trash2, X } from '@lucide/vue';
import { nextTick, onMounted, ref } from 'vue';
import { clearProfiles } from '@/composables/organizationProfiles';
import { clearReports } from '@/lib/engineeringReports';
import { draftState } from '@/lib/guestDraft';
import { revisionArchive } from '@/lib/revisionArchive';
import { home } from '@/routes';
import { clearGuestData } from '@/routes/studio';

defineProps<{ landing?: boolean; disabled?: boolean }>();
const emit = defineEmits<{ changed: [] }>();
const page = usePage<{
    sessionMinutes: number;
    privacyOperator: string | null;
    privacyEmail: string | null;
}>();
const headings = {
    privacy: 'Privacy and data',
    terms: 'Beta terms',
    feedback: 'Feedback',
};
const panel = ref<keyof typeof headings>('privacy');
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

function open(section: keyof typeof headings) {
    panel.value = section;
    confirming.value = false;
    problem.value = '';
    result.value = '';

    if (section === 'privacy') {
        void read();
    }

    dialog.value?.showModal();
    dialog.value?.scrollTo(0, 0);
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
        await revisionArchive({ action: 'clear' });
    } catch {
        message +=
            ' PDF archive deletion failed. Clear site data in browser settings.';
    }

    try {
        clearReports();
        clearProfiles();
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
        <div
            class="flex flex-wrap items-center gap-x-3 font-semibold text-teal-800"
        >
            <button
                type="button"
                class="inline-flex min-h-9 items-center gap-1.5 font-semibold text-teal-800 hover:underline"
                :disabled="disabled"
                @click="open('privacy')"
            >
                <ShieldCheck :size="16" />Privacy
            </button>
            <button
                type="button"
                class="min-h-9 hover:underline"
                :disabled="disabled"
                @click="open('terms')"
            >
                Beta terms
            </button>
            <button
                v-if="page.props.privacyEmail"
                type="button"
                class="min-h-9 hover:underline"
                :disabled="disabled"
                @click="open('feedback')"
            >
                Feedback
            </button>
        </div>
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
                        {{ confirming ? 'Clear my data?' : headings[panel] }}
                    </h2>
                    <button
                        type="button"
                        class="grid size-10 cursor-pointer place-items-center rounded-full hover:bg-slate-100"
                        :aria-label="'Close ' + panel"
                        :disabled="busy"
                        @click="dialog?.close()"
                    >
                        <X :size="20" />
                    </button>
                </div>
                <div v-if="confirming" class="space-y-4 p-5">
                    <p>
                        This ends your guest session, including undo and redo
                        history, deletes the saved plan and organization
                        profiles, engineering reports, archived PDFs and
                        revision notes in this browser and turns off autosave.
                        The saved plan may differ from the one open now.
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
                <div v-else-if="panel === 'terms'" class="space-y-4 p-5">
                    <p
                        class="rounded-xl bg-teal-50 p-4 font-semibold text-teal-950"
                    >
                        OPPM Studio is a free guest beta
                        <span v-if="page.props.privacyOperator">
                            operated by {{ page.props.privacyOperator }}</span
                        >. No account or subscription is required.
                    </p>
                    <section>
                        <h3 class="font-bold text-slate-900">Your plans</h3>
                        <p>
                            You keep your rights to your work. Only use material
                            you have permission to share. We process it to run
                            the service. Leave out confidential, sensitive and
                            identifying records.
                        </p>
                    </section>
                    <section>
                        <h3 class="font-bold text-slate-900">
                            Keep your own copies
                        </h3>
                        <p>
                            Features and availability may change. Sessions can
                            expire and browser drafts can be lost. Save a PDF
                            for your records and an unchanged YAML export to
                            edit later on this installation. Exports may not
                            work on a different installation.
                        </p>
                    </section>
                    <section>
                        <h3 class="font-bold text-slate-900">
                            Check before relying on a plan
                        </h3>
                        <p>
                            Examples and AI suggestions are planning aids. Check
                            dates, budgets and official requirements yourself.
                            Your AI provider’s terms apply when you use its
                            services.
                        </p>
                    </section>
                    <section>
                        <h3 class="font-bold text-slate-900">Fair use</h3>
                        <p>
                            Use Studio lawfully. Do not disrupt other visitors,
                            bypass request limits or try to access someone
                            else’s data. We may restrict misuse or pause the
                            beta for maintenance.
                        </p>
                    </section>
                    <p v-if="page.props.privacyEmail">
                        Questions?
                        <a
                            class="font-semibold text-teal-800 underline"
                            :href="'mailto:' + page.props.privacyEmail"
                            >{{ page.props.privacyEmail }}</a
                        >
                    </p>
                </div>
                <div v-else-if="panel === 'feedback'" class="space-y-4 p-5">
                    <p>
                        What were you trying to do? Tell us what happened and
                        what you expected. For a bug, include your device,
                        browser and the steps to reproduce it.
                    </p>
                    <p class="rounded-xl bg-amber-50 p-4 text-amber-950">
                        Leave out personal details, passwords, project files and
                        screenshots of private work.
                    </p>
                    <p>
                        Your email app opens a draft. Studio adds only the
                        address and subject. Nothing is sent until you send it.
                    </p>
                    <a
                        class="flex min-h-11 items-center justify-center rounded-lg bg-teal-800 px-4 font-semibold text-white hover:bg-teal-900"
                        :href="
                            'mailto:' +
                            page.props.privacyEmail +
                            '?subject=OPPM%20Studio%20feedback'
                        "
                        >Open email draft</a
                    >
                    <p>
                        No email app? Write to
                        <strong class="select-all">{{
                            page.props.privacyEmail
                        }}</strong>
                        with the subject “OPPM Studio feedback”.
                    </p>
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
                            Resource plans and reports, organization profiles,
                            logos, document references and revision selections
                            are stored separately in this browser until deleted.
                            YAML exports can include local resource reports and
                            private recovery notes. Studio restores them on this
                            device. Comparison exports send the selected
                            metadata, notes and changes for PDF rendering.
                            Selected branding is sent to generate PDFs. Saving a
                            revision stores a readable PDF, comparison data
                            (tasks, dashboard, risks and board actions), author,
                            timestamp and notes on this browser until deleted.
                            Anyone using this browser profile can access them.
                            Deleting a branding profile does not erase archived
                            PDFs. One encrypted draft stays until replaced,
                            deleted or removed by your browser. Anyone using
                            this profile can see its title, progress and save
                            time and restore it.
                        </p>
                    </div>
                    <section>
                        <h3 class="font-bold text-slate-900">Guest session</h3>
                        <p>
                            Studio uses cookies to keep your session and protect
                            requests. Laravel Cloud in Singapore processes your
                            plan text, assignments, progress and imports to
                            display, update and export your plan. Restoring a
                            draft sends it back to Studio.
                        </p>
                        <p class="mt-2">
                            Session access expires after
                            {{ page.props.sessionMinutes }} minutes of
                            inactivity. Requests trigger checks for expired
                            session files at 15-minute intervals. Files can
                            remain longer when the service is idle.
                        </p>
                    </section>
                    <details>
                        <summary
                            class="cursor-pointer font-bold text-slate-900"
                        >
                            Usage counts, hosting logs and email
                        </summary>
                        <p class="mt-2">
                            On the public beta we count gallery visits, demo
                            starts, video starts and finishes for each cut, plan
                            creation, plan PDF downloads, downloads of each
                            white paper and the worksheet separately, and
                            resumed work once per action per session each UTC
                            day. We also count which public demo you explore
                            first that day in that session. We use the existing
                            session to avoid repeat counts. The counters contain
                            no identifiers or plan content. We store anonymous
                            daily totals in a managed database in Singapore for
                            the current UTC calendar month and the previous 12
                            months. Older rows are removed on the next activity
                            or report check. Clearing your session leaves those
                            totals unchanged. We skip counting when your browser
                            sends Do Not Track or Global Privacy Control.
                        </p>
                        <p class="mt-2">
                            Our hosting and network providers process IP
                            addresses, browser details, request paths, times and
                            errors to deliver the service, prevent abuse and
                            diagnose faults. Hosting logs follow the provider’s
                            retention settings.
                        </p>
                        <p class="mt-2">
                            If you email us, we and our email provider process
                            your address and message to respond and investigate.
                            Keep personal records out of reports. Clearing a
                            plan does not delete logs or emails.
                        </p>
                    </details>
                    <details>
                        <summary
                            class="cursor-pointer font-bold text-slate-900"
                        >
                            Downloads and AI tools
                        </summary>
                        <p class="mt-2">
                            PDF and YAML files are readable. Store them
                            securely. Studio does not send your plan directly to
                            an AI provider. Review prompts before sharing them.
                            External copies follow the recipient’s privacy
                            practices.
                        </p>
                    </details>
                    <details>
                        <summary
                            class="cursor-pointer font-bold text-slate-900"
                        >
                            Your choices and privacy requests
                        </summary>
                        <p class="mt-2">
                            You can turn off autosave, edit or export your plan
                            and clear your data below. Contact us about access,
                            correction, deletion or objections to processing.
                            You may raise concerns with the Philippine National
                            Privacy Commission.
                        </p>
                    </details>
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
