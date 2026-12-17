<script setup>
// A Loop on an automation's board: it repeats a job until a device's state
// holds. The state is the one wired into it, or else the one the block before
// it compares (an AND or an OR passes along its first one's). While it counts
// and the state doesn't hold, its Do fires every so often; once the state
// holds, or an AND or an OR it's wired after turns off, its Done fires and it
// stops. It says so when the state holds already, as then there's nothing to
// repeat. Without "until" it repeats on and on while it counts, and has no
// Done. Started again while it repeats, it starts over.
import { computed, inject } from 'vue';
import { Handle, Position, useVueFlow } from '@vue-flow/core';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import Comparison from '@/Components/Automations/Comparison.vue';
import DurationInput from '@/Components/Automations/DurationInput.vue';
import MdSwitch from '@/Components/MdSwitch.vue';
import { LOGIC, OPERATORS, compares, duration_text, on_new_state, restarted, use_compared_state } from '@/composables/use_automations';
import { value_text } from '@/composables/use_devices';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { until, operator, value, amount, unit }: until the state compares so (or on and on
    // without until), a round every amount units
    data: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const editable = inject('editable');
const { updateNodeData, edges, removeEdges, findNode } = useVueFlow();

// Saved before it could do without, it has "until"
const has_until = computed(() => props.data.until !== false);

const { device, ability, is_passed } = use_compared_state(props.id);

const set = (changes) => updateNodeData(props.id, changes);

on_new_state(ability, () => set(restarted(props.data, ability.value)));

const holds_now = computed(
    () => has_until.value && Boolean(ability.value) && compares(props.data, device.value.state[ability.value.field]),
);

// Without "until", Done never fires: its wires go too
const set_until = (until) => {
    if (!until) {
        removeEdges(edges.value.filter((edge) => edge.source === props.id && edge.sourceHandle === 'done'));
    }

    set({ until });
};

// The AND or OR it's wired after, which also ends it as it turns off: "AND", "OR" or null
const logic_before = computed(() => {
    const type = edges.value
        .filter((edge) => edge.target === props.id)
        .map((edge) => findNode(edge.source)?.type)
        .find((type) => LOGIC.includes(type));

    return type ? type.toUpperCase() : null;
});

const done_when = computed(() => (logic_before.value ? `once it holds, or the ${logic_before.value} turns off` : 'once it holds'));

// e.g. "Until Temperature ≥ 20°C"
const subtitle = computed(() => {
    if (!has_until.value) {
        return 'On and on';
    }

    if (!ability.value) {
        return 'Wire a state in';
    }

    const operator = OPERATORS.find((operator) => operator.value === props.data.operator)?.label ?? '=';

    return `Until ${ability.value.control.label} ${operator} ${value_text(device.value, ability.value, props.data.value)}`;
});
</script>

<template>
    <BlockCard :id="id" title="Loop" :subtitle="subtitle" icon="sym_r_repeat" tone="orange" :selected="selected">
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="loop">
            <div class="loop__until">
                <span>Repeat until a state holds</span>
                <MdSwitch
                    class="nodrag"
                    :model-value="has_until"
                    label="Repeat until a state holds"
                    :disabled="!editable"
                    @update:model-value="set_until"
                />
            </div>

            <template v-if="has_until">
                <Comparison
                    :device="device"
                    :ability="ability"
                    :is-passed="is_passed"
                    :operator="data.operator"
                    :value="data.value"
                    :disabled="!editable"
                    @update="set"
                />

                <div v-if="holds_now" class="loop__note">
                    <q-icon name="sym_r_info" size="18px" />
                    It holds already, so there's nothing to repeat. It repeats once it doesn't.
                </div>
            </template>

            <div v-else class="loop__note">
                <q-icon name="sym_r_all_inclusive" size="18px" />
                Repeats on and on: from when the board is saved, or while the output wired into it is on.
            </div>

            <div class="loop__label">A round every</div>
            <DurationInput :amount="data.amount" :unit="data.unit" label="Every" :disabled="!editable" @update="set" />
        </div>

        <BlockOutput handle="do" name="Do" :when="`every ${duration_text(data)}`" />
        <BlockOutput v-if="has_until" handle="done" name="Done" :when="done_when" />
    </BlockCard>
</template>

<style scoped>
.loop {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 4px 16px 8px;
}

.loop__until {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    font-size: 14px;
}

.loop__note {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 8px 12px;
    border-radius: 12px;
    background: var(--tone-container);
    color: var(--tone-on-container);
    font-size: 13px;
    line-height: 1.4;
}

.loop__label {
    margin-top: 4px;
    font-size: 12px;
    font-weight: 500;
    letter-spacing: 0.4px;
    color: var(--md-on-surface-variant);
}
</style>
