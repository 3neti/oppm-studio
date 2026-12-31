<script setup lang="ts">
import { Play, X } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import { videoActivity } from '@/routes';

const props = defineProps<{ cut: 'executive' | 'walkthrough' }>();
const short = computed(() => props.cut === 'executive');
const title = computed(() =>
    short.value ? '90-second overview' : 'Full walkthrough',
);
const dialog = ref<HTMLDialogElement>();
const video = ref<HTMLVideoElement>();
const opened = ref(false);
const failed = ref(false);
const sent = new Set<string>();

async function show() {
    failed.value = false;
    opened.value = true;
    dialog.value?.showModal();
    await nextTick();
    await video.value?.play().catch(() => {
        /* Native controls allow manual playback. */
    });
}
function stop() {
    video.value?.pause();
    opened.value = false;
}
function count(kind: 'start' | 'finish') {
    const event = props.cut + '_' + kind;
    const key = new Date().toISOString().slice(0, 10) + event;

    if (
        sent.has(key) ||
        navigator.doNotTrack === '1' ||
        ('globalPrivacyControl' in navigator && navigator.globalPrivacyControl)
    ) {
        return;
    }

    const token = document.cookie
        .split('; ')
        .find((c) => c.startsWith('XSRF-TOKEN='))
        ?.slice(11);

    if (!token) {
        return;
    }

    sent.add(key);
    void fetch(videoActivity.url(event), {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token),
        },
    }).catch(() => sent.delete(key));
}
</script>
<template>
    <div :class="short ? 'my-3' : 'mt-6'">
        <button
            type="button"
            class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full bg-teal-800 px-5 py-3 text-sm font-semibold text-white hover:bg-teal-900 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-teal-800"
            @click="show"
        >
            <Play :size="16" fill="currentColor" aria-hidden="true" />{{
                short
                    ? 'Watch the 90-second overview'
                    : 'Watch the walkthrough · 3:10'
            }}
        </button>
        <dialog
            ref="dialog"
            :aria-label="title"
            class="m-auto w-[min(96vw,1200px)] max-w-none rounded-xl bg-[#092e2b] text-left text-white backdrop:bg-black/75"
            @close="stop"
        >
            <div
                class="flex items-center justify-between gap-2 pr-1 pl-4 text-sm"
            >
                <strong>The First 100 Orders · {{ title }}</strong>
                <button
                    type="button"
                    aria-label="Close video"
                    class="grid size-12 shrink-0 cursor-pointer place-items-center"
                    autofocus
                    @click="dialog?.close()"
                >
                    <X :size="22" />
                </button>
            </div>
            <video
                v-if="opened"
                ref="video"
                :aria-label="title"
                class="aspect-video max-h-[72dvh] w-full bg-black"
                playsinline
                controls
                :src="'/films/' + cut + '.mp4'"
                @playing="count('start')"
                @ended="count('finish')"
                @error="failed = true"
            >
                <track
                    default
                    kind="captions"
                    srclang="en"
                    label="English"
                    :src="'/films/' + cut + '.vtt'"
                />
            </video>
            <div class="flex flex-wrap justify-between gap-2 px-4 py-3 text-sm">
                <span v-if="failed" role="alert"
                    >Playback failed. Try downloading the video.</span
                >
                <span v-else>Simulation · AI narration · English captions</span>
                <a class="underline" :href="'/films/' + cut + '.mp4'" download
                    >Download MP4</a
                >
            </div>
        </dialog>
    </div>
</template>
