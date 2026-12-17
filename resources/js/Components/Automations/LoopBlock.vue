<script setup>
// A Loop on an automation's board: it repeats a job until a device's state
// holds. The state is the one wired into it, or else the one the block before
// it compares. While it counts and the state doesn't hold, its Do fires every
// so often; once the state holds, its Done fires and it stops. It says so when
// the state holds already, as then there's nothing to repeat. Started again
// while it repeats, it starts over.
import { computed, inject } from 'vue';
import { Handle, Position, useVueFlow } from '@vue-flow/core';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import Comparison from '@/Components/Automations/Comparison.vue';
import DurationInput from '@/Components/Automations/DurationInput.vue';
import { OPERATORS, compares, duration_text, on_new_state, restarted, use_compared_state, value_text } from '@/composables/use_automations';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { operator, value, amount, unit }: until the state compares so, a round every amount units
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
const { updateNodeData } = useVueFlow();

const { device, ability, is_passed } = use_compared_state(props.id);

const set = (changes) => updateNodeData(props.id, changes);

on_new_state(ability, () => set(restarted(props.data, ability.value)));

const holds_now = computed(() => Boolean(ability.value) && compares(props.data, device.value.state[ability.value.field]));

// e.g. "Until Temperature ≥ 20°C"
const subtitle = computed(() => {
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
            <div class="loop__label">Repeat until</div>
            <Comparison
                :device="device"
                :ability="ability"
                :is-passed="is_passed"
                :operator="data.operator"
                :value="data.value"
                :disabled="!editable"
                @update="set"
            />

            <div v-if="holds_now" class="loop__holds">
                <q-icon name="sym_r_info" size="18px" />
                It holds already, so there's nothing to repeat. It repeats once it doesn't.
            </div>

            <div class="loop__label">A round every</div>
            <DurationInput :amount="data.amount" :unit="data.unit" label="Every" :disabled="!editable" @update="set" />
        </div>

        <BlockOutput handle="do" name="Do" :when="`every ${duration_text(data)}`" />
        <BlockOutput handle="done" name="Done" when="once it holds" />
    </BlockCard>
</template>

<style scoped>
.loop {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 4px 16px 8px;
}

.loop__holds {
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
