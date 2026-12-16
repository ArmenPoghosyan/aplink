<script setup>
// A condition on an automation's board: the device state wired into it is
// compared with a value. The moment that turns true, the Set State blocks
// wired out of its Then output run; the moment it turns false, those of its
// Else output. Numbers compare with =, ≠, >, <, ≥ and ≤; on or off, choices
// and colours with = and ≠.
import { computed, inject, watch } from 'vue';
import { Handle, Position, useNodeConnections, useVueFlow } from '@vue-flow/core';
import { useStore } from 'vuex';
import BlockCard from '@/Components/Automations/BlockCard.vue';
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

// The device state wired in, if any
const input = useNodeConnections({ handleType: 'target', handleId: 'in' });

const field = computed(() => input.value[0]?.sourceHandle ?? null);
const device = computed(() => {
    const source = input.value[0] && findNode(input.value[0].source);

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
                <div class="condition__operators nodrag" role="radiogroup" aria-label="Compare">
                    <button
                        v-for="operator in operators"
                        :key="operator.value"
                        type="button"
                        role="radio"
                        class="condition__operator"
                        :class="{ 'condition__operator--selected': data.operator === operator.value }"
                        :aria-checked="data.operator === operator.value"
                        :disabled="!editable"
                        @click="set({ operator: operator.value })"
                    >
                        {{ operator.label }}
                    </button>
                </div>

                <ValueInput
                    :device="device"
                    :ability="ability"
                    :model-value="data.value"
                    :disabled="!editable"
                    @update:model-value="set({ value: $event })"
                />
            </template>
        </div>

        <!-- "out" is Then's id since before Else -->
        <div class="condition-output">
            <span class="condition-output__when">turns true</span>
            <span class="condition-output__name">Then</span>
            <Handle id="out" type="source" :position="Position.Right" />
        </div>
        <div class="condition-output">
            <span class="condition-output__when">turns false</span>
            <span class="condition-output__name">Else</span>
            <Handle id="else" type="source" :position="Position.Right" />
        </div>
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

/* One row of segmented buttons */
.condition__operators {
    display: flex;
    padding: 3px;
    border-radius: 14px;
    background: var(--md-surface-container-high);
}

.condition__operator {
    flex: 1;
    height: 32px;
    border: 0;
    border-radius: 11px;
    background: transparent;
    color: var(--md-on-surface-variant);
    font: inherit;
    font-size: 16px;
    font-weight: 500;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.condition__operator:hover:not(:disabled) {
    background: color-mix(in srgb, var(--md-on-surface) 6%, transparent);
}

.condition__operator:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.condition__operator:disabled {
    cursor: default;
}

.condition__operator--selected,
.condition__operator--selected:hover:not(:disabled) {
    background: var(--tone-solid);
    color: var(--tone-on-solid);
}

/* Then and Else, each an output on the right edge */
.condition-output {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    min-height: 36px;
    padding: 0 20px 0 16px;
    font-size: 14px;
}

.condition-output__when {
    font-size: 12px;
    color: var(--md-on-surface-variant);
}

.condition-output__name {
    font-weight: 500;
}
</style>
