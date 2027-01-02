<script setup lang="ts">
import { computed } from 'vue';
import { leadPace } from '@/composables/leadPace';
const props = defineProps<{
    measure: string;
    baseline: number;
    target?: number;
    days: number;
}>();
const leads = defineModel<{ label: string; daily: number }[]>({
    required: true,
});
const pace = computed(() => leadPace(props.baseline, props.target, props.days));
const sales = computed(() => /\bsold$|\bsales\b/i.test(props.measure));
const unit = computed(() =>
    sales.value ? props.measure.replace(/ sold$/i, '').toLowerCase() : 'units',
);
const options = computed(() =>
    sales.value
        ? [
              ['Follow-ups', 'Follow up with interested buyers'],
              ['New contacts', 'Reach out to potential customers'],
              ['Product posts', 'Publish product posts'],
          ]
        : [
              ['Progress checks', 'Check progress with the team'],
              ['Outreach', 'Contact a stakeholder'],
          ],
);
function toggle(label: string) {
    const i = leads.value.findIndex((l) => l.label === label);

    if (i >= 0) {
        leads.value.splice(i, 1);
    } else if (leads.value.length < 3) {
        leads.value.push({ label, daily: 1 });
    }
}
function span(n: number) {
    return n + (n === 1 ? ' day' : ' days');
}
</script>
<template>
    <div class="grid gap-2">
        <section v-if="pace" class="rounded-xl bg-teal-950 p-4 text-white">
            <p class="text-xs text-teal-100">
                {{ measure }} · {{ baseline }} of {{ target }}
            </p>
            <template v-if="pace.remaining">
                <strong class="mt-1 block text-xl"
                    >{{ pace.remaining }} {{ unit }} to go</strong
                >
                <p>
                    {{ pace.remaining }} ÷ {{ span(days) }} ≈
                    {{
                        pace.average.toLocaleString('en-US', {
                            maximumFractionDigits: 2,
                        })
                    }}
                    per day
                </p>
                <p
                    v-if="pace.extra"
                    class="mt-2 border-t border-teal-700 pt-2 text-sm text-teal-100"
                >
                    One way to get there &middot; {{ pace.low + 1 }} on
                    {{ span(pace.extra) }} and {{ pace.low }} on
                    {{ span(pace.regular) }}.
                </p>
            </template>
            <strong v-else>Target reached. No additional units needed.</strong>
        </section>
        <p v-else>
            Set your starting count, target and duration to see the pace.
        </p>
        <p>
            Choose up to three activities you control. Set a daily target for
            each.
        </p>
        <button
            v-for="[label, description] in options"
            :key="label"
            type="button"
            :aria-pressed="leads.some((l) => l.label === label)"
            :disabled="
                leads.length >= 3 && !leads.some((l) => l.label === label)
            "
            @click="toggle(label)"
        >
            {{ description }}
        </button>
        <fieldset
            v-for="(lead, i) in leads"
            :key="i"
            class="grid gap-1 border-t border-teal-900/20 pt-1"
        >
            <label v-if="!options.some(([label]) => label === lead.label)"
                >Activity name<input
                    v-model="lead.label"
                    maxlength="18"
                    required
            /></label>
            <label class="flex items-center justify-between gap-2"
                >{{ lead.label || 'Activity' }} per day<input
                    v-model.number="lead.daily"
                    type="number"
                    min="1"
                    :max="Math.floor(999999999 / days)"
                    required
            /></label>
            <div class="flex items-center justify-between">
                <strong v-if="lead.daily > 0"
                    >{{ lead.daily * days }} over {{ span(days) }}</strong
                ><button
                    class="remove"
                    type="button"
                    @click="leads.splice(i, 1)"
                >
                    Remove
                </button>
            </div>
        </fieldset>
        <button
            v-if="leads.length < 3"
            type="button"
            @click="leads.push({ label: '', daily: 1 })"
        >
            + Add another activity
        </button>
    </div>
</template>
<style scoped>
button {
    cursor: pointer;
    border-radius: 8px;
    padding: 6px 10px;
    background: #e3f2eb;
    text-align: left;
    font-weight: 600;
}
button[aria-pressed='true'] {
    background: #006750;
    color: white;
}
button[aria-pressed='true']::before {
    content: '✓ ';
}
button:disabled {
    opacity: 0.45;
}
input {
    width: 100%;
    display: block;
    padding: 6px;
    border: 1px solid #8aada3;
    background: white;
    border-radius: 6px;
}
input[type='number'] {
    width: 76px;
    padding: 3px 6px;
}
.remove {
    padding: 0;
    background: transparent;
    text-decoration: underline;
    font-size: 12px;
}
</style>
