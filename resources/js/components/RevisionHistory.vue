<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import {
    downloadBlob,
    exportProfile,
    exporting,
    profileError,
} from '@/composables/organizationProfiles';
import type { OrganizationProfile } from '@/composables/organizationProfiles';
import { comparedRevisions, revisionArchive } from '@/lib/revisionArchive';
import type { ArchivedPdf } from '@/lib/revisionArchive';
import { compareRevisions } from '@/lib/revisionComparison';

const props = defineProps<{
    project: string;
    profile: OrganizationProfile;
    series: string;
    href: string;
    revision: number;
}>();
const emit = defineEmits<{ choose: [number] }>();
const inlinePdf =
    typeof navigator !== 'undefined' && navigator.pdfViewerEnabled !== false;
const modal = ref<HTMLDialogElement>();
const rows = ref<ArchivedPdf[]>([]);
const left = ref(1);
const right = ref(2);
const author = ref('');
const note = ref('');
const error = ref('');
const busy = ref(false);
const exists = computed(() =>
    rows.value.some((row) => row.revision === props.revision),
);
const next = computed(() => (rows.value.at(-1)?.revision ?? 0) + 1);
const selected = computed(() =>
    comparedRevisions(rows.value, left.value, right.value),
);
const report = computed(() =>
    selected.value.length === 2
        ? compareRevisions(selected.value[0], selected.value[1])
        : null,
);
const urls = ref<Record<number, string>>({});
async function downloadComparison(dossier = false) {
    if (!report.value || exporting.value) {
        return;
    }

    const params = new URLSearchParams(props.href.split('?')[1]);
    const kind = params.has('book_from')
        ? 'Board book'
        : params.has('meeting')
          ? params.get('packet') === '1'
              ? 'Board packet'
              : 'Meeting summary'
          : 'Standalone OPPM';
    const originals = [...selected.value].sort(
        (a, b) => a.revision - b.revision,
    );
    const sources = originals.map(
        ({ author, saved, note, classification }) => ({
            author,
            saved: new Date(saved).toISOString().slice(0, 16).replace('T', ' '),
            note,
            classification,
        }),
    );
    error.value = '';
    await exportProfile(
        props.href,
        props.profile,
        false,
        report.value.to,
        false,
        { ...report.value, project: props.project, kind, sources },
        dossier ? originals.map((row) => row.blob) : undefined,
    );
    error.value = profileError.value;
}
function label(n: number) {
    return 'Rev. ' + String(n).padStart(2, '0');
}
function release() {
    Object.values(urls.value).forEach((url) => URL.revokeObjectURL(url));
    urls.value = {};
    rows.value = [];
}
onBeforeUnmount(release);
async function refresh() {
    const entries = await revisionArchive({
        action: 'read',
        series: props.series,
    });

    if (!modal.value?.open) {
        return;
    }

    release();
    rows.value = entries;
    left.value = entries.at(-2)?.revision ?? entries.at(-1)?.revision ?? 1;
    right.value = entries.at(-1)?.revision ?? 1;

    for (const row of entries) {
        urls.value[row.revision] = URL.createObjectURL(row.blob);
    }
}
async function open() {
    modal.value?.showModal();
    error.value = '';
    busy.value = true;

    try {
        await refresh();
    } catch {
        error.value = 'Could not open the PDF archive. Check browser storage.';
    } finally {
        busy.value = false;
    }
}
async function save() {
    if (
        busy.value ||
        exists.value ||
        !author.value.trim() ||
        !note.value.trim()
    ) {
        return;
    }

    busy.value = true;
    error.value = '';
    const { revision, profile, series, href } = props;

    try {
        const pdf = await exportProfile(href, profile, false, revision, true);

        if (!pdf) {
            error.value = profileError.value || 'Could not generate PDF.';

            return;
        }

        await revisionArchive({
            action: 'add',
            entry: {
                ...pdf,
                series,
                revision,
                author: author.value.trim(),
                note: note.value.trim(),
                saved: Date.now(),
                classification: profile.classification,
            },
        });
        note.value = '';
        await refresh();
    } catch (e) {
        error.value =
            e instanceof DOMException && e.name === 'ConstraintError'
                ? 'Already saved in another tab. Reopen history.'
                : 'Could not save the PDF. Check browser storage and reopen history.';
    } finally {
        busy.value = false;
    }
}
async function remove(revision: number) {
    if (
        !confirm(
            'Delete the saved PDF and notes for ' +
                label(revision) +
                ' from this browser?',
        )
    ) {
        return;
    }

    try {
        await revisionArchive({
            action: 'delete',
            series: props.series,
            revision,
        });
        await refresh();
    } catch {
        error.value = 'Could not delete this revision.';
    }
}
</script>
<template>
    <span class="history">
        <button type="button" @click="open">Revision history</button>
        <dialog
            ref="modal"
            aria-label="Revision history"
            @close="release"
            @cancel="busy && $event.preventDefault()"
        >
            <header>
                <div>
                    <strong>Revision history</strong> · {{ profile.reference
                    }}<br />{{ profile.organization }} · {{ rows.length }} saved
                </div>
                <button type="button" :disabled="busy" @click="modal?.close()">
                    Close history
                </button>
            </header>
            <p>
                Save a copy of the current PDF on this browser. Anyone using
                this browser profile can read it. Download a backup before
                clearing site data.
            </p>
            <p v-if="error" role="alert">{{ error }}</p>
            <div v-if="exists" class="controls">
                {{ label(revision) }} is archived. Its PDF and notes are locked.
                <button
                    v-if="next <= 99"
                    type="button"
                    @click="emit('choose', next)"
                >
                    Prepare {{ label(next) }}
                </button>
            </div>
            <div v-else class="controls">
                <label
                    >Revised by<input
                        v-model="author"
                        maxlength="80"
                        autocomplete="off"
                /></label>
                <label class="note"
                    >Change note<input
                        v-model="note"
                        maxlength="400"
                        placeholder="What changed and why?"
                /></label>
                <button
                    type="button"
                    :disabled="
                        busy || exporting || !author.trim() || !note.trim()
                    "
                    @click="save"
                >
                    Save {{ label(revision) }}
                </button>
            </div>
            <div v-if="rows.length > 1" class="controls">
                Compare
                <select v-model.number="left" aria-label="First revision">
                    <option
                        v-for="row in rows"
                        :key="row.revision"
                        :value="row.revision"
                        :disabled="row.revision === right"
                    >
                        {{ label(row.revision) }}
                    </option>
                </select>
                with<select v-model.number="right" aria-label="Second revision">
                    <option
                        v-for="row in rows"
                        :key="row.revision"
                        :value="row.revision"
                        :disabled="row.revision === left"
                    >
                        {{ label(row.revision) }}
                    </option>
                </select>
            </div>
            <section
                v-if="report"
                aria-label="Executive revision comparison"
                class="report"
            >
                <strong
                    >Executive update · {{ label(report.from) }} →
                    {{ label(report.to) }}</strong
                >
                <p>{{ report.narrative }}</p>
                <div class="controls">
                    <button
                        type="button"
                        :disabled="exporting"
                        @click="downloadComparison(true)"
                    >
                        {{
                            exporting
                                ? 'Preparing PDF…'
                                : 'Download revision dossier'
                        }}
                    </button>
                    <button
                        type="button"
                        :disabled="exporting"
                        @click="downloadComparison()"
                    >
                        Download comparison PDF
                    </button>
                    <small
                        >The dossier includes the comparison and both archived
                        revisions. Sends the comparison, revision notes and
                        branding to Studio for rendering. The original PDFs stay
                        in this browser.</small
                    >
                </div>
                <details v-if="report.changes.length">
                    <summary>
                        Review {{ report.changes.length }} changes
                    </summary>
                    <table>
                        <thead>
                            <tr>
                                <th>Tracked field</th>
                                <th>{{ label(report.from) }}</th>
                                <th>{{ label(report.to) }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(change, index) in report.changes"
                                :key="index"
                            >
                                <th>
                                    <small v-if="change.date"
                                        >{{ change.date }} · </small
                                    >{{ change.label }}
                                </th>
                                <td>{{ change.before }}</td>
                                <td>{{ change.after }}</td>
                            </tr>
                        </tbody>
                    </table>
                </details>
            </section>
            <div class="pair">
                <article v-for="row in selected" :key="row.revision">
                    <strong
                        >{{ label(row.revision) }} ·
                        {{ row.classification }}</strong
                    >
                    <div>
                        {{ row.author }} ·
                        {{ new Date(row.saved).toLocaleString() }}
                    </div>
                    <p>{{ row.note }}</p>
                    <div class="controls">
                        <button
                            type="button"
                            @click="downloadBlob(row.blob, row.filename)"
                        >
                            Download {{ label(row.revision) }}
                        </button>
                        <a
                            :href="urls[row.revision]"
                            target="_blank"
                            rel="noopener"
                            >Open PDF</a
                        >
                        <button
                            type="button"
                            :disabled="busy"
                            @click="remove(row.revision)"
                        >
                            Delete {{ label(row.revision) }}
                        </button>
                    </div>
                    <iframe
                        v-if="inlinePdf"
                        :src="urls[row.revision] + '#toolbar=0&view=FitH'"
                        :title="'Archived PDF ' + label(row.revision)"
                    ></iframe>
                    <p v-else>Use Open PDF or Download to view this copy.</p>
                </article>
            </div>
        </dialog>
    </span>
</template>
<style scoped>
.history {
    font: 13px/1.45 system-ui;
    color: #144740;
}
button,
a {
    cursor: pointer;
    text-decoration: underline;
    font-weight: 600;
}
dialog {
    margin: auto;
    padding: 20px;
    background: #f2f7f6;
    color: inherit;
    width: min(96vw, 1600px);
    max-height: 94dvh;
    border-radius: 14px;
    overflow: auto;
    text-align: left;
}
dialog::backdrop {
    background: #102c3999;
}
header,
.controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    margin: 8px 0;
}
header {
    justify-content: space-between;
}
strong {
    font-size: 18px;
}
input,
select {
    background: white;
    color: #143a35;
    border: 1px solid #97b5b0;
    border-radius: 6px;
    padding: 6px;
}
input {
    display: block;
    width: 100%;
}
.note {
    flex: 1 1 260px;
}
.controls button:first-of-type {
    background: #00685d;
    color: white;
    border-radius: 6px;
    padding: 8px 12px;
    text-decoration: none;
}
button:disabled {
    opacity: 0.5;
    cursor: default;
}
.pair {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr));
    gap: 16px;
}
article {
    min-width: 0;
    background: white;
    padding: 12px;
    border-radius: 10px;
    overflow-wrap: anywhere;
}
p {
    margin: 6px 0;
}
iframe {
    width: 100%;
    height: 52vh;
    border: 0;
}
[role='alert'] {
    color: #98221c;
}
.report {
    background: white;
    border-left: 4px solid #00776a;
    padding: 12px 16px;
    margin-bottom: 12px;
    font-size: 14px;
    overflow-wrap: anywhere;
}
.report summary {
    cursor: pointer;
    font-weight: 700;
    color: #00685d;
}
.report table {
    width: 100%;
    table-layout: fixed;
    font-size: 13px;
    margin-top: 8px;
}
.report th,
.report td {
    text-align: left;
    padding: 6px 10px;
    border-bottom: 2px solid white;
    vertical-align: top;
}
.report tbody th {
    background: #f3f6fa;
}
.report td {
    background: #fff3dc;
    color: #714306;
}
.report td:last-child {
    background: #def5ed;
    color: #10463d;
}
</style>
