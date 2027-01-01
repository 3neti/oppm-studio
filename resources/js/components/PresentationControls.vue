<script setup lang="ts">
import { Maximize, Monitor } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';

const props = defineProps<{
    project: string;
    cutoff: string;
    step: number;
    total: number;
    label: string;
    headline: string;
    movement?: string;
}>();
const emit = defineEmits<{ navigate: [number] }>();
const audience = shallowRef<Window | null>(null);
const presenterFull = ref(false);
const audienceFull = ref(false);
const error = ref('');
let startedFullscreen = false;

function syncFullscreen() {
    presenterFull.value = !!document.fullscreenElement;
    audienceFull.value = !!audience.value?.document.fullscreenElement;
}

async function fullscreen(doc: Document = document) {
    error.value = '';

    try {
        if (doc.fullscreenElement) {
            await doc.exitFullscreen();
        } else {
            await doc.documentElement.requestFullscreen();

            if (doc === document) {
                startedFullscreen = true;
            }
        }
    } catch {
        error.value = 'Full screen unavailable. Maximize the window instead.';
    }
}

function keydown(event: KeyboardEvent) {
    if (
        event.defaultPrevented ||
        event.ctrlKey ||
        event.metaKey ||
        event.altKey ||
        event.isComposing
    ) {
        return;
    }

    const target = event.target as HTMLElement | null;

    if (
        target?.closest?.(
            'input, textarea, select, [contenteditable], dialog',
        ) ||
        document.querySelector('dialog[open]')
    ) {
        return;
    }

    const key = event.key;

    if (key === ' ' && target?.closest?.('button, a')) {
        return;
    }

    if (key === 'f' || key === 'F') {
        event.preventDefault();

        if (!event.repeat) {
            void fullscreen(event.view?.document ?? document);
        }

        return;
    }

    let next: number;

    if (['ArrowRight', 'ArrowDown', 'PageDown', ' '].includes(key)) {
        next = props.step + 1;
    } else if (['ArrowLeft', 'ArrowUp', 'PageUp'].includes(key)) {
        next = props.step - 1;
    } else if (key === 'Home') {
        next = 0;
    } else if (key === 'End') {
        next = props.total - 1;
    } else if (/^[1-7]$/.test(key)) {
        next = Number(key) - 1;
    } else {
        return;
    }

    event.preventDefault();

    if (!event.repeat && next >= 0 && next < props.total) {
        emit('navigate', next);
    }
}

function detached() {
    audience.value = null;
    audienceFull.value = false;
}

function closeAudience() {
    const win = audience.value;
    detached();

    if (win && !win.closed) {
        win.close();
    }
}

function toggleAudience() {
    error.value = '';

    if (audience.value) {
        closeAudience();

        return;
    }

    const win = window.open('', '_blank', 'popup,width=1280,height=800');

    if (!win) {
        error.value =
            'Allow pop-ups for Studio, then open the audience window again.';

        return;
    }

    win.opener = null;
    win.document.title = 'Audience · ' + props.project;
    win.document.documentElement.lang = 'en';
    win.document.body.style.margin = '0';
    // Share the sheet fonts without copying any of the presenter’s page content.
    document.fonts.forEach((face) => {
        if (
            ['Arimo', 'Open Sans'].includes(
                face.family.replaceAll('"', '').replaceAll("'", ''),
            )
        ) {
            win.document.fonts.add(face);
        }
    });
    win.addEventListener('pagehide', detached, { once: true });
    win.addEventListener('keydown', keydown);
    win.document.addEventListener('fullscreenchange', syncFullscreen);
    audience.value = win;
}

onMounted(() => {
    syncFullscreen();
    document.addEventListener('fullscreenchange', syncFullscreen);
    window.addEventListener('pagehide', closeAudience);
    window.addEventListener('keydown', keydown);
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', keydown);
    window.removeEventListener('pagehide', closeAudience);
    document.removeEventListener('fullscreenchange', syncFullscreen);
    closeAudience();

    if (startedFullscreen && document.fullscreenElement) {
        void document.exitFullscreen();
    }
});
</script>
<template>
    <div class="mb-3">
        <div class="flex gap-2">
            <button
                class="flex min-h-10 flex-1 cursor-pointer items-center justify-center gap-1 rounded-lg border border-teal-800 px-1 font-semibold"
                :aria-pressed="!!audience"
                @click="toggleAudience"
            >
                <Monitor :size="15" />{{
                    audience ? 'Close audience' : 'Open audience'
                }}
            </button>
            <button
                class="flex min-h-10 flex-1 cursor-pointer items-center justify-center gap-1 rounded-lg border border-teal-800 px-1 font-semibold"
                @click="fullscreen()"
            >
                <Maximize :size="15" />{{
                    presenterFull ? 'Exit full screen' : 'Full screen'
                }}
            </button>
        </div>
        <p class="mt-2 text-xs text-slate-600">
            {{
                audience
                    ? 'Share only the Audience window. Press F there for full screen.'
                    : 'Arrow keys or PgUp / PgDn to move · 1–7 to jump · F for full screen'
            }}
        </p>
        <p v-if="error" role="alert">{{ error }}</p>
        <Teleport v-if="audience" :to="audience.document.body">
            <main
                style="
                    height: 100dvh;
                    display: flex;
                    flex-direction: column;
                    background: #102f2b;
                    color: white;
                    font-family: system-ui, sans-serif;
                "
            >
                <header
                    style="
                        display: flex;
                        gap: 2vw;
                        align-items: center;
                        justify-content: space-between;
                        padding: 1.3vh 2vw;
                    "
                >
                    <div>
                        <div
                            style="
                                color: #a7e5cf;
                                font-size: clamp(12px, 1.5vw, 20px);
                            "
                        >
                            {{ project }} · {{ cutoff }} · {{ step + 1 }} /
                            {{ total }} ·
                            {{ label }}
                        </div>
                        <div
                            aria-live="polite"
                            style="
                                font:
                                    clamp(22px, 3vw, 46px) Georgia,
                                    serif;
                                margin-top: 4px;
                            "
                        >
                            {{ headline }}
                        </div>
                        <p
                            v-if="movement"
                            style="
                                margin: 6px 0 0;
                                color: #a7e5cf;
                                font-size: clamp(13px, 1.4vw, 21px);
                            "
                        >
                            {{ movement }}
                        </p>
                    </div>
                    <button
                        v-if="!audienceFull"
                        style="
                            border: 1px solid #90b8ab;
                            background: transparent;
                            border-radius: 9px;
                            padding: 12px;
                            color: white;
                            cursor: pointer;
                        "
                        @click="fullscreen(audience.document)"
                    >
                        Full screen
                    </button>
                </header>
                <div style="display: flex; gap: 4px" aria-hidden="true">
                    <span
                        v-for="n in total"
                        :key="n"
                        :style="{
                            height: '4px',
                            flex: 1,
                            background: n <= step + 1 ? '#72dfb9' : '#42645f',
                        }"
                    />
                </div>
                <div style="flex: 1; min-height: 0; padding: 1vh 1vw">
                    <slot />
                </div>
            </main>
        </Teleport>
    </div>
</template>
