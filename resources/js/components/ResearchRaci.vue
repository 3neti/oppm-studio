<script setup lang="ts">
import { computed, ref, watch, useId } from 'vue';
import type { ResearchMember, ResearchTask } from '@/composables/planningBrief';
import { researchRoles } from '@/composables/planningBrief';
import { applyRaci, parseRaci, raciPrompt } from '@/composables/researchRaci';
import type { RaciProposal, RaciRole } from '@/composables/researchRaci';

const props = defineProps<{
    team: ResearchMember[];
    tasks: ResearchTask[];
    index?: number;
}>();
const emit = defineEmits<{ stage: [owners: ResearchTask['owners']] }>();
const proposals = defineModel<RaciProposal[]>({ required: true });
const heading = useId();
const panel = ref<HTMLDialogElement>();
const reply = ref('');
const message = ref('');
const choices = ref<Partial<Record<RaciRole, boolean>>>({});
const titles = computed(() => props.tasks.map((t) => t.title));
const task = computed(() => props.tasks[props.index ?? 0]);
const proposal = computed(() =>
    proposals.value.find((p) => p.title === task.value?.title),
);
const declinedAll = computed(() =>
    proposal.value?.suggestions.every(
        (item) => choices.value[item.role] === false,
    ),
);
const prompt = computed(() => raciPrompt(props.team, titles.value));
const approved = computed(
    () => Object.values(choices.value).filter(Boolean).length,
);
watch(
    () => props.team,
    () => {
        reply.value = '';
    },
);
function open() {
    message.value = '';
    choices.value = {};
    panel.value?.showModal();
}
async function copy() {
    try {
        await navigator.clipboard.writeText(prompt.value);
        message.value = 'Prompt copied. Paste it into your AI assistant.';
    } catch {
        panel.value?.querySelector('textarea')?.select();
        message.value = 'Copy the selected prompt manually.';
    }
}
function submit() {
    try {
        if (props.index === undefined) {
            proposals.value = parseRaci(reply.value, props.team, titles.value);
        } else if (declinedAll.value) {
            panel.value?.close();
            proposals.value = proposals.value.filter(
                (item) => item.title !== task.value.title,
            );

            return;
        } else if (proposal.value && approved.value) {
            const owners = applyRaci(
                task.value.owners,
                props.team,
                proposal.value,
                choices.value,
            );
            panel.value?.close();
            emit('stage', owners);

            return;
        }

        panel.value?.close();
    } catch (error) {
        message.value = (error as Error).message;
    }
}
function current(role: RaciRole) {
    return (
        task.value.owners?.[role] ||
        (['R', 'A'].includes(role) ? props.team[0]?.name : 'Unassigned')
    );
}
</script>
<template>
    <div>
        <button
            v-if="index === undefined || proposal"
            type="button"
            class="rounded-lg border border-teal-600 bg-white px-3 py-2 text-sm font-semibold text-teal-900"
            @click="open"
        >
            {{ index === undefined ? 'AI RACI suggestions' : 'Review RACI' }}
        </button>
        <dialog
            ref="panel"
            :aria-labelledby="heading"
            class="m-auto max-h-[92dvh] w-[min(94vw,40rem)] rounded-2xl bg-white text-teal-950 shadow-xl backdrop:bg-slate-950/50"
        >
            <div class="p-4 sm:p-6">
                <template v-if="index === undefined">
                    <h2 :id="heading" class="text-xl font-bold">
                        AI RACI suggestions
                    </h2>
                    <p v-if="!team.length" class="mt-3">
                        Save the team in Manage Team first. Include
                        organizational roles to help your AI match people to
                        tasks.
                    </p>
                    <template v-else>
                        <p class="my-3 text-sm">
                            Review the task titles, initials and roles before
                            sharing them with your AI. Studio sends nothing
                            automatically.
                        </p>
                        <textarea
                            readonly
                            aria-label="RACI prompt"
                            :value="prompt"
                            class="h-36 w-full rounded-lg border border-teal-200 bg-teal-50 p-2 text-sm"
                        ></textarea>
                        <button
                            type="button"
                            class="my-2 font-semibold underline"
                            @click="copy"
                        >
                            Copy RACI prompt
                        </button>
                        <label class="block text-sm font-semibold"
                            >AI response (JSON)<textarea
                                v-model="reply"
                                maxlength="48000"
                                class="mt-1 block h-32 w-full rounded-lg border border-teal-300 p-2 font-mono text-sm font-normal"
                            ></textarea>
                        </label>
                        <p class="mt-2 text-xs">
                            Loading replaces suggestions only. Review each task
                            before changing assignments.
                        </p>
                    </template>
                </template>
                <template v-else-if="proposal">
                    <p
                        class="text-xs font-semibold tracking-wider text-teal-700 uppercase"
                    >
                        Task {{ index + 1 }} · AI suggestions
                    </p>
                    <h2
                        :id="heading"
                        class="mt-1 text-base font-bold sm:text-xl"
                    >
                        {{ proposal.title }}
                    </h2>
                    <div
                        v-for="item in proposal.suggestions"
                        :key="item.role"
                        class="mt-3 rounded-lg border border-teal-100 bg-teal-50/60 p-3"
                    >
                        <div
                            class="flex flex-wrap justify-between gap-1 text-xs"
                        >
                            <strong class="text-teal-800"
                                >{{ item.role }} ·
                                {{ researchRoles[item.role] }}</strong
                            ><span>Current · {{ current(item.role) }}</span>
                        </div>
                        <p class="mt-1 text-sm">
                            <b>{{
                                team.find((m) => m.code === item.code)?.name
                            }}</b>
                            ·
                            {{
                                team.find((m) => m.code === item.code)?.role ||
                                item.code
                            }}
                        </p>
                        <p class="my-1 text-sm text-slate-700">
                            {{ item.reason }}
                        </p>
                        <div class="flex gap-2">
                            <button
                                v-for="decision in [true, false]"
                                :key="String(decision)"
                                type="button"
                                :aria-label="
                                    (decision ? 'Approve ' : 'Decline ') +
                                    researchRoles[item.role]
                                "
                                :aria-pressed="choices[item.role] === decision"
                                class="rounded-md border border-teal-700/30 bg-white px-3 py-2 text-xs font-semibold aria-pressed:bg-teal-800 aria-pressed:text-white"
                                @click="
                                    choices[item.role] = decision;
                                    message = '';
                                "
                            >
                                {{ decision ? 'Approve' : 'Decline' }}
                            </button>
                        </div>
                    </div>
                </template>
            </div>
            <footer
                class="sticky bottom-0 border-t border-teal-100 bg-white p-3"
            >
                <p v-if="message" role="status" class="mb-2 text-sm">
                    {{ message }}
                </p>
                <p v-if="index !== undefined" class="mb-2 text-xs">
                    {{ approved }} approved · Other assignments stay unchanged.
                    Save changes on the task to confirm.
                </p>
                <div
                    class="flex items-center justify-end gap-3 text-sm font-semibold"
                >
                    <button type="button" @click="panel?.close()">
                        Cancel
                    </button>
                    <button
                        v-if="team.length"
                        type="button"
                        class="rounded-lg bg-teal-800 px-3 py-2 text-white disabled:opacity-50"
                        :disabled="
                            index === undefined
                                ? !reply.trim()
                                : !approved && !declinedAll
                        "
                        @click="submit"
                    >
                        {{
                            index === undefined
                                ? 'Load suggestions'
                                : declinedAll
                                  ? 'Dismiss suggestions'
                                  : 'Preview on sheet'
                        }}
                    </button>
                </div>
            </footer>
        </dialog>
    </div>
</template>
