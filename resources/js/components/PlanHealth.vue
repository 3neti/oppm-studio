<script setup lang="ts">
import { Activity, ChevronRight, X, CircleCheck } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import type { HealthFinding } from '@/composables/planHealth';

defineProps<{
    warnings: HealthFinding[];
    urgent: HealthFinding[];
    day: number;
}>();
const emit = defineEmits<{
    close: [];
    open: [finding: HealthFinding, urgent: boolean];
}>();
const heading = ref<HTMLElement>();
onMounted(() => heading.value?.focus({ preventScroll: true }));
</script>
<template>
    <aside
        aria-label="Plan Health"
        class="absolute inset-0 z-20 flex flex-col border-l border-slate-200 bg-white text-[13px] text-slate-800 shadow-lg md:static md:w-[390px] md:shrink-0"
    >
        <header
            class="flex items-center gap-2.5 border-b border-slate-200 px-5 py-3.5"
        >
            <Activity :size="17" class="text-teal-800" />
            <h2
                ref="heading"
                tabindex="-1"
                class="text-base font-semibold outline-none"
            >
                Plan Health
            </h2>
            <span
                class="rounded-md bg-teal-50 px-2 py-1 text-xs font-semibold text-teal-800"
                >Day {{ day }}</span
            >
            <button
                aria-label="Close Plan Health"
                class="ml-auto cursor-pointer rounded-md p-1.5 hover:bg-slate-100"
                @click="emit('close')"
            >
                <X :size="17" />
            </button>
        </header>
        <div class="space-y-6 overflow-y-auto p-5">
            <slot />
            <section
                v-for="section in [
                    { name: 'Plan warnings', items: warnings, urgent: false },
                    { name: 'Immediate risks', items: urgent, urgent: true },
                ]"
                :key="section.name"
            >
                <h3
                    class="mb-2 flex items-center justify-between font-semibold"
                >
                    {{ section.name
                    }}<span
                        class="rounded-full px-2 py-0.5 text-xs"
                        :class="
                            !section.items.length
                                ? 'bg-teal-50 text-teal-900'
                                : section.urgent
                                  ? 'bg-red-100 text-red-900'
                                  : 'bg-amber-100 text-amber-900'
                        "
                        >{{ section.items.length }}</span
                    >
                </h3>
                <p
                    v-if="!section.items.length"
                    class="flex items-center gap-2 rounded-lg bg-teal-50 p-3 text-teal-900"
                >
                    <CircleCheck :size="16" />{{
                        section.urgent
                            ? 'No immediate risks.'
                            : 'No plan warnings found.'
                    }}
                </p>
                <button
                    v-for="item in section.items"
                    :key="item.kind + item.index"
                    @click="emit('open', item, section.urgent)"
                    class="mb-2 block w-full cursor-pointer rounded-lg border border-slate-200 p-3 text-left hover:border-teal-600 focus-visible:outline-teal-700"
                >
                    <span class="flex items-center justify-between"
                        ><span
                            class="rounded px-2 py-0.5 text-xs font-semibold"
                            :class="
                                section.urgent
                                    ? 'bg-red-100 text-red-900'
                                    : 'bg-amber-100 text-amber-900'
                            "
                            >{{ item.label }}</span
                        ><ChevronRight :size="15" class="text-slate-500"
                    /></span>
                    <span class="mt-1.5 block font-semibold">{{
                        item.title
                    }}</span>
                    <span class="mt-1 block text-xs leading-5 text-slate-600">{{
                        item.reason
                    }}</span>
                </button>
            </section>
            <p
                class="border-t border-slate-200 pt-3 text-xs leading-5 text-slate-500"
            >
                Checks cover RACI assignments, objective links, dates and
                written claims about funding, task progress and risks. Select a
                row to review it.
            </p>
        </div>
    </aside>
</template>
