<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowRight, LockKeyhole, FileText, FolderOpen } from '@lucide/vue';
import { home, studio, openLocalProject, localReference } from '@/routes';
const props = defineProps<{
    projects: {
        key: string;
        title: string;
        description: string;
        reference: boolean;
        savedAt: string | null;
    }[];
    active: string | null;
    privateKey: string | null;
    saveError: string | null;
    revision: string;
}>();
const form = useForm({ revision: props.revision, replace: false, plan: '' });
function openProject(key: string) {
    if (
        props.active &&
        !props.privateKey &&
        !window.confirm(
            'Replace the active plan and clear undo history? Export any edits you want to keep first.',
        )
    ) {
        return;
    }

    form.replace = !!props.active;
    form.post(openLocalProject.url(key));
}
</script>
<template>
    <div class="min-h-dvh bg-[#f3f7f5] text-[#103c34]">
        <Head title="My Projects" />
        <header class="border-b border-teal-900/10 bg-white">
            <div
                class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-5 py-5"
            >
                <Link :href="home()" class="text-lg font-bold"
                    >OPPM Studio</Link
                >
                <span
                    class="flex items-center gap-2 rounded-full bg-teal-50 px-3 py-1 text-xs font-semibold"
                    ><LockKeyhole :size="14" /> Local only</span
                >
            </div>
        </header>
        <main class="mx-auto max-w-5xl px-5 py-10 sm:py-14">
            <h1 class="font-serif text-5xl tracking-tight">My Projects</h1>
            <p class="mt-3 text-sm text-teal-950/75">
                Each project saves separately on this Mac after you apply an
                edit. Closing the browser or clearing guest data keeps these
                files.
            </p>
            <Link
                v-if="active && !saveError && !privateKey"
                :href="studio()"
                class="mt-6 flex items-center gap-3 rounded-xl bg-[#103c34] px-5 py-4 text-white"
                ><FolderOpen class="shrink-0" /><span
                    >Resume · {{ active }}</span
                ><ArrowRight class="ml-auto shrink-0"
            /></Link>
            <p v-if="saveError" role="alert" class="mt-4 text-red-800">
                {{ saveError }}
            </p>
            <p v-if="form.hasErrors" role="alert" class="mt-4 text-red-800">
                {{ Object.values(form.errors)[0] }}
            </p>
            <div class="mt-8 grid gap-5 sm:grid-cols-2">
                <article
                    v-for="(project, i) in projects"
                    :key="project.key"
                    class="flex flex-col rounded-2xl border border-teal-900/15 bg-white p-6 shadow-sm"
                >
                    <div class="flex items-center justify-between">
                        <h2 class="text-2xl font-bold">{{ project.title }}</h2>
                        <span class="font-mono text-xs text-teal-700"
                            >0{{ i + 1 }}</span
                        >
                    </div>
                    <p
                        class="mt-3 flex-1 text-sm leading-relaxed text-slate-600"
                    >
                        {{ project.description }}
                    </p>
                    <p class="mt-4 text-xs font-semibold text-teal-800">
                        {{
                            project.savedAt
                                ? 'Saved ' +
                                  new Date(project.savedAt).toLocaleString()
                                : 'Original copy'
                        }}
                    </p>
                    <div class="mt-4 flex flex-wrap items-center gap-4">
                        <button
                            :aria-label="
                                (project.savedAt ? 'Resume ' : 'Open ') +
                                project.title
                            "
                            :disabled="form.processing"
                            class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg bg-teal-800 px-4 text-sm font-semibold text-white hover:bg-teal-950 disabled:opacity-50"
                            @click="openProject(project.key)"
                        >
                            {{ project.savedAt ? 'Resume' : 'Open in Studio' }}
                            <ArrowRight :size="16" />
                        </button>
                        <a
                            v-if="project.reference"
                            :href="localReference.url(project.key)"
                            target="_blank"
                            rel="noopener"
                            class="flex items-center gap-2 text-sm font-semibold underline"
                            ><FileText :size="16" />Original PDF</a
                        >
                    </div>
                </article>
            </div>
            <p v-if="!projects.length">
                No local projects have been added on this computer.
            </p>
        </main>
    </div>
</template>
