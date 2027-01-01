<script setup lang="ts">
import type { boardFollowUp } from '@/composables/decisionRegister';
defineProps<{
    summary: NonNullable<ReturnType<typeof boardFollowUp>>;
    expanded?: boolean;
}>();
</script>
<template>
    <section
        aria-label="Previous board decisions"
        class="my-3 rounded-lg border border-teal-900/15 bg-white p-3 text-xs wrap-anywhere"
    >
        <strong class="text-sm">Previous board decisions</strong>
        <p class="mt-1 text-teal-800">As of {{ summary.date }}</p>
        <p class="my-1 font-bold">{{ summary.counts }}</p>
        <article
            v-for="item in summary.rows.slice(0, expanded ? 5 : 1)"
            :key="item.id"
            class="mt-2 border-t border-teal-900/10 pt-2"
        >
            <strong
                :class="
                    item.status === 'Overdue'
                        ? 'text-red-800'
                        : item.status === 'Completed'
                          ? 'text-teal-800'
                          : 'text-amber-800'
                "
                >{{ item.status }} · {{ item.owner }}</strong
            >
            <p class="my-1">{{ item.action }}</p>
            <p class="text-slate-600">
                Due {{ item.due
                }}<template v-if="item.history.length">
                    · {{ item.history.at(-1)?.result }}
                    {{ item.history.at(-1)?.date }}</template
                >
            </p>
        </article>
        <p v-if="summary.rows.length > (expanded ? 5 : 1)" class="mt-2">
            See Board decisions for the full register.
        </p>
        <p class="mt-2 font-semibold">{{ summary.prompt }}</p>
    </section>
</template>
