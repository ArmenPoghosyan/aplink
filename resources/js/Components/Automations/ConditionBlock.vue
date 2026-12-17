<script setup>
// A condition on an automation's board: the device state wired into it is
// compared with a value. The moment that turns true its Then output fires,
// the moment it turns false its Else output. With another block firing into
// it, e.g. another condition's Else ("else if"), it checks only when that one
// fires instead: Then if it's true at that moment, Else if not. Numbers
// compare with =, ≠, >, <, ≥ and ≤; on or off, choices and colours with = and ≠.
import { computed, inject, watch } from 'vue';
import { Handle, Position, useNodeConnections, useVueFlow } from '@vue-flow/core';
import { useStore } from 'vuex';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import SegmentedButtons from '@/Components/Automations/SegmentedButtons.vue';
import ValueInput from '@/Components/Automations/ValueInput.vue';
import { operators_for, value_text } from '@/composables/use_automations';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { operator, value }
    data: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const store = useStore();
const editable = inject('editable');
const { findNode, updateNodeData } = useVueFlow();

// What's wired in: the device state it compares, and blocks that fire into it
const inputs = useNodeConnections({ handleType: 'target', handleId: 'in' });

const state_input = computed(() => inputs.value.find((input) => findNode(input.source)?.type === 'device'));
const checks_when_fired = computed(() => inputs.value.length > (state_input.value ? 1 : 0));

const field = computed(() => state_input.value?.sourceHandle ?? null);
const device = computed(() => {
    const source = state_input.value && findNode(state_input.value.source);

    return source ? store.getters['devices/find'](source.data.device) : null;
});
const ability = computed(() => {
    const ability = device.value && field.value && store.state.catalog.abilities[field.value];

    return ability ? { field: field.value, ...ability } : null;
});

const operators = computed(() => operators_for(ability.value));

const set = (changes) => updateNodeData(props.id, changes);

// Wired to another state, the value starts over, and so does an operator the
// new state can't use
let last_field = field.value;

watch(field, (now) => {
    if (now && last_field && now !== last_field) {
        const kept = operators.value.some((operator) => operator.value === props.data.operator);

        set({ operator: kept ? props.data.operator : '=', value: null });
    }

    if (now) {
        last_field = now;
    }
});
</script>

<template>
    <BlockCard :id="id" title="Condition" :subtitle="ability ? `${device.name} · ${ability.control.label}` : 'Wire a state in'" icon="sym_r_rule" tone="violet" :selected="selected">
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="condition">
            <div v-if="ability" class="condition__now">
                Now <strong>{{ value_text(device, ability, device.state[ability.field]) }}</strong>
            </div>
            <div v-else class="condition__now">Wire a device's state into this block to compare it.</div>

            <template v-if="ability">
                <SegmentedButtons
                    :options="operators"
                    :model-value="data.operator"
                    label="Compare"
                    :disabled="!editable"
                    @update:model-value="set({ operator: $event })"
                />

                <ValueInput
                    :device="device"
                    :ability="ability"
                    :model-value="data.value"
                    :disabled="!editable"
                    @update:model-value="set({ value: $event })"
                />
            </template>

            <div v-if="checks_when_fired" class="condition__now">Checks each time a block fires into it.</div>
        </div>

        <!-- "out" is Then's id since before Else -->
        <BlockOutput handle="out" name="Then" :when="checks_when_fired ? 'is true' : 'turns true'" />
        <BlockOutput handle="else" name="Else" :when="checks_when_fired ? 'is false' : 'turns false'" />
    </BlockCard>
</template>

<style scoped>
.condition {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 4px 16px 8px;
}

.condition__now {
    font-size: 13px;
    color: var(--md-on-surface-variant);
}

.condition__now strong {
    color: var(--md-on-surface);
    font-weight: 500;
}

</style>
