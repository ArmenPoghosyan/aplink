<script setup>
// A Switch on an automation's board: a device's state goes through its cases
// from the top, and the first one it matches is its output that's on. When it
// matches none, Default is. So thresholds go from the highest down: > 75, > 50,
// > 25. The output that's on for the state as it is now is lit, and a case
// moves up or down with its wires. The state is the one wired into it, or else the
// one the block before it compares, passed along. Wired after another block's
// output, it counts only while that output is on. With a block firing into it
// it checks only when that one fires instead.
import { computed, inject, nextTick } from 'vue';
import { Handle, Position, useVueFlow } from '@vue-flow/core';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import ValueInput from '@/Components/Automations/ValueInput.vue';
import { compares, new_case, on_new_state, operators_for, restarted, use_compared_state } from '@/composables/use_automations';
import { value_text } from '@/composables/use_devices';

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

// The output that's on for the state as it is now: the first case it matches, or "default"
const on_now = computed(() => {
    if (!ability.value) {
        return null;
    }

    const now = device.value.state[ability.value.field];

    return props.data.cases.find((item) => compares(item, now))?.id ?? 'default';
});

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

// One place up (-1) or down (1), with the wires from its output
const move_case = (index, by) => {
    const cases = [...props.data.cases];

    [cases[index], cases[index + by]] = [cases[index + by], cases[index]];
    set_cases(cases);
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

            <div>The first case from the top that matches is on. The lit one is on now.</div>
            <div v-if="fired_only">Checks each time a block fires into it.</div>
        </div>

        <!-- The same height each, with the case's output at its end -->
        <div
            v-for="(item, index) in data.cases"
            :key="item.id"
            class="switch__case"
            :class="{ 'switch__case--on': on_now === item.id }"
        >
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
                icon="sym_r_more_vert"
                :aria-label="`Case ${index + 1} options`"
            >
                <q-menu anchor="bottom right" self="top right">
                    <q-list dense>
                        <q-item v-close-popup clickable :disable="index === 0" @click="move_case(index, -1)">
                            <q-item-section avatar>
                                <q-icon name="sym_r_arrow_upward" />
                            </q-item-section>
                            <q-item-section>Move up</q-item-section>
                        </q-item>
                        <q-item v-close-popup clickable :disable="index === data.cases.length - 1" @click="move_case(index, 1)">
                            <q-item-section avatar>
                                <q-icon name="sym_r_arrow_downward" />
                            </q-item-section>
                            <q-item-section>Move down</q-item-section>
                        </q-item>
                        <q-item v-close-popup clickable @click="remove_case(item)">
                            <q-item-section avatar>
                                <q-icon name="sym_r_delete" />
                            </q-item-section>
                            <q-item-section>Remove</q-item-section>
                        </q-item>
                    </q-list>
                </q-menu>
            </q-btn>

            <Handle :id="item.id" type="source" :position="Position.Right" />
        </div>

        <div v-if="editable && data.cases.length < MAX_CASES" class="switch__add">
            <q-btn class="nodrag" flat rounded dense no-caps icon="sym_r_add" label="Add case" @click="add_case" />
        </div>

        <BlockOutput
            handle="default"
            name="Default"
            when="matches none"
            :class="{ 'switch__case--on': on_now === 'default' }"
        />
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

/* The output that's on for the state as it is now */
.switch__case--on {
    background: var(--tone-container);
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
