<script setup lang="ts">
import type { linkedBriefing } from '@/composables/linkedBriefing';
import { pdf } from '@/routes/studio';
const props = defineProps<{ brief: ReturnType<typeof linkedBriefing> }>();
function printable(packet: boolean) {
    return pdf.url({
        query: {
            revision: props.brief.revision,
            consolidated: props.brief.digest,
            packet: packet ? 1 : 0,
            download: 1,
        },
    });
}
</script>
<template>
    <section
        aria-label="Linked project briefing"
        class="space-y-2 rounded-xl border border-teal-900/15 bg-white p-3 text-[13px] leading-snug wrap-anywhere"
    >
        <header class="rounded-lg bg-teal-950 p-3 text-white">
            <h3 class="font-bold">{{ brief.title }} · {{ brief.leader }}</h3>
            <p class="text-xs text-teal-100">
                {{ brief.date }} ·
                {{ brief.savedAt ? 'Saved copy' : 'Original copy' }}
            </p>
            <p class="mt-2 font-semibold">{{ brief.progress }}</p>
            <p>{{ brief.score }}</p>
        </header>
        <div class="rounded-lg bg-teal-50 p-2">
            <strong>Current board PDFs · includes recovery plans</strong>
            <div class="flex gap-4 font-semibold text-teal-900 underline">
                <a :href="printable(false)">Meeting summary</a>
                <a :href="printable(true)">Board packet</a>
            </div>
            Private evidence references and review notes are omitted.
        </div>
        <p>
            <strong>Parent task · {{ brief.status }}</strong>
        </p>
        <p class="font-semibold">{{ brief.exposure }}</p>
        <ul class="space-y-1">
            <li v-for="flag in brief.flags" :key="flag.code">
                <strong
                    :class="
                        flag.kind === 'Mismatch'
                            ? 'text-amber-900'
                            : 'text-red-800'
                    "
                    >{{ flag.kind }}</strong
                >
                · {{ flag.title }}
            </li>
        </ul>
        <p v-for="risk in brief.immediate" :key="risk.id">
            Risk {{ risk.id }} · {{ risk.title }}
        </p>
        <h3 class="border-t border-teal-900/10 pt-2 font-bold">
            {{ brief.recovery }}
        </h3>
        <article
            v-for="item in brief.actions"
            :key="item.id"
            class="space-y-1 rounded-lg bg-teal-50 p-2"
        >
            <strong>{{ item.status }} · {{ item.title }}</strong>
            <p>{{ item.owner }} · Due {{ item.due }} · {{ item.action }}</p>
            <p v-if="item.plan">Plan for {{ item.finish }} · {{ item.plan }}</p>
            <p v-if="item.reference">Evidence · {{ item.reference }}</p>
            <p v-if="item.decision">
                {{ item.actor }} {{ item.closedOn }} · {{ item.decision }}
            </p>
        </article>
        <p
            v-if="brief.actions.some((a) => a.closedOn) && brief.flags.length"
            class="text-xs text-slate-700"
        >
            Closing an action does not clear a live discrepancy or risk.
        </p>
        <p class="font-semibold text-teal-900">{{ brief.next }}</p>
    </section>
</template>
