<script setup>
// A Switch on an automation's board: a device's state goes through its cases
// in order, and the first one it matches is its output that's on. When it
// matches none, Default is. The state is the one wired into it, or else the
// one the block before it compares, passed along. Wired after another block's
// output, it counts only while that output is on. With a block firing into it
// it checks only when that one fires instead.
import { computed, inject, nextTick } from 'vue';
import { Handle, Position, useVueFlow } from '@vue-flow/core';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import ValueInput from '@/Components/Automations/ValueInput.vue';
import { new_case, on_new_state, operators_for, restarted, use_compared_state, value_text } from '@/composables/use_automations';

defineOptions({ inheritAttrs: false });

// Up to as many cases as the server takes
const MAX_CASES = 12;

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { cases: [{ id, operator, value }] }: each case's id names its output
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
const { updateNodeData, updateNodeInternals, edges, removeEdges } = useVueFlow();

const { device, ability, is_passed, fired_only } = use_compared_state(props.id);

const operators = computed(() => operators_for(ability.value));

const set_cases = (cases) => updateNodeData(props.id, { cases });

const set_case = (index, changes) =>
    set_cases(props.data.cases.map((item, at) => (at === index ? { ...item, ...changes } : item)));

on_new_state(ability, () => set_cases(props.data.cases.map((item) => ({ ...item, ...restarted(item, ability.value) }))));

// Its outputs moved: the board places their wires again
const outputs_changed = () => nextTick(() => updateNodeInternals([props.id]));

const add_case = () => {
    set_cases([...props.data.cases, new_case()]);
    outputs_changed();
};

// With the wires from its output
const remove_case = (removed) => {
    removeEdges(edges.value.filter((edge) => edge.source === props.id && edge.sourceHandle === removed.id));
    set_cases(props.data.cases.filter((item) => item.id !== removed.id));
    outputs_changed();
};
</script>

<template>
    <BlockCard
        :id="id"
        title="Switch"
        :subtitle="ability ? `${device.name} · ${ability.control.label}` : 'Wire a state in'"
        icon="sym_r_alt_route"
        tone="violet"
        :selected="selected"
    >
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="switch">
            <div v-if="ability">
                {{ ability.control.label }} now <strong>{{ value_text(device, ability, device.state[ability.field]) }}</strong>
                <template v-if="is_passed"> · from the block before</template>
            </div>
            <div v-else>Wire a device's state in, or wire it after a Condition or a Switch.</div>

            <div v-if="fired_only">Checks each time a block fires into it.</div>
        </div>

        <!-- The same height each, with the case's output at its end -->
        <div v-for="(item, index) in data.cases" :key="item.id" class="switch__case">
            <template v-if="ability">
                <q-select
                    class="nodrag switch__operator"
                    :model-value="item.operator"
                    :options="operators"
                    :disable="!editable"
                    :aria-label="`Case ${index + 1} compares`"
                    outlined
                    dense
                    rounded
                    emit-value
                    map-options
                    options-dense
                    @update:model-value="set_case(index, { operator: $event })"
                />

                <ValueInput
                    compact
                    :device="device"
                    :ability="ability"
                    :model-value="item.value"
                    :disabled="!editable"
                    @update:model-value="set_case(index, { value: $event })"
                />
            </template>
            <span v-else class="switch__name">Case {{ index + 1 }}</span>

            <q-space />

            <q-btn
                v-if="editable && data.cases.length > 1"
                class="nodrag"
                flat
                round
                dense
                size="sm"
                icon="sym_r_remove"
                :aria-label="`Remove case ${index + 1}`"
                @click="remove_case(item)"
            />

            <Handle :id="item.id" type="source" :position="Position.Right" />
        </div>

        <div v-if="editable && data.cases.length < MAX_CASES" class="switch__add">
            <q-btn class="nodrag" flat rounded dense no-caps icon="sym_r_add" label="Add case" @click="add_case" />
        </div>

        <BlockOutput handle="default" name="Default" when="matches none" />
    </BlockCard>
</template>

<style scoped>
.switch {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 4px 16px 8px;
    font-size: 13px;
    color: var(--md-on-surface-variant);
}

.switch strong {
    color: var(--md-on-surface);
    font-weight: 500;
}

.switch__case {
    position: relative;
    display: flex;
    align-items: center;
    gap: 8px;
    height: 48px;
    padding: 0 20px 0 16px;
}

.switch__operator {
    width: 76px;
}

.switch__name {
    font-size: 14px;
    font-weight: 500;
}

.switch__add {
    padding: 0 12px;
}
</style>
