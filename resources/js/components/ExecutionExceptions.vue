<script setup lang="ts">
import { computed } from 'vue';
import type { ExceptionItem } from '@/composables/executionExceptions';
const props = defineProps<{ items: ExceptionItem[]; cutoff: string }>();
const groups = computed(() =>
    (
        [
            'Overdue checkpoint',
            'Intervention',
            'Missing evidence',
            'Forecast risk',
            'Recovered',
            'Met',
        ] as const
    )
        .map((kind) => ({
            kind,
            rows: props.items.filter((i) => i.kind === kind),
        }))
        .filter((group) => group.rows.length),
);
const styles = {
    'Overdue checkpoint': 'bg-rose-100 text-rose-950 border-rose-600',
    Intervention: 'bg-amber-50 text-amber-950 border-amber-500',
    'Missing evidence': 'bg-indigo-50 text-indigo-950 border-indigo-500',
    'Forecast risk': 'bg-orange-50 text-orange-950 border-orange-500',
    Recovered: 'bg-teal-50 text-teal-950 border-teal-600',
    Met: 'bg-teal-50 text-teal-950 border-teal-600',
};
</script>
<template>
    <section
        aria-label="Execution exceptions"
        aria-live="polite"
        class="space-y-2 text-xs"
    >
        <header class="rounded-lg bg-teal-950 px-3 py-2 text-white">
            <h4 class="font-serif text-xl">Exceptions · {{ cutoff }}</h4>
            <p>Only dated results confirm an earlier checkpoint.</p>
        </header>
        <div
            v-for="group in groups"
            :key="group.kind"
            :class="styles[group.kind]"
            class="rounded-lg border-l-4 p-3"
        >
            <h5 class="font-bold tracking-wide uppercase">
                {{ group.kind }} · {{ group.rows.length }}
            </h5>
            <ul class="divide-y divide-current/10">
                <li
                    v-for="(item, index) in group.rows"
                    :key="index"
                    class="pt-1 pb-1 last:pb-0"
                >
                    <strong class="block text-sm">{{ item.label }}</strong
                    >{{ item.detail }}
                </li>
            </ul>
        </div>
        <p v-if="!groups.length">No exceptions identified at this cutoff.</p>
    </section>
</template>
