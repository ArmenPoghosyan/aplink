<script setup>
// The state a Condition or a Loop compares, as it is now, and what it's
// compared with: =, ≠, >, <, ≥ or ≤ for a number, = or ≠ for the rest
import { computed } from 'vue';
import SegmentedButtons from '@/Components/Automations/SegmentedButtons.vue';
import ValueInput from '@/Components/Automations/ValueInput.vue';
import { operators_for } from '@/composables/use_automations';
import { value_text } from '@/composables/use_devices';

const props = defineProps({
    // The device and the ability of the state, null while there's none
    device: {
        type: Object,
        default: null,
    },
    ability: {
        type: Object,
        default: null,
    },
    // Whether the state is passed along from the block before
    isPassed: {
        type: Boolean,
        default: false,
    },
    operator: {
        type: String,
        default: '=',
    },
    value: {
        type: [Boolean, Number],
        default: null,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

// What changed: { operator } or { value }
const emit = defineEmits(['update']);

const operators = computed(() => operators_for(props.ability));
</script>

<template>
    <div class="comparison">
        <div v-if="ability" class="comparison__now">
            {{ ability.control.label }} now <strong>{{ value_text(device, ability, device.state[ability.field]) }}</strong>
            <template v-if="isPassed"> · from the block before</template>
        </div>
        <div v-else class="comparison__now">Wire a device's state in, or wire it after a Condition or a Switch.</div>

        <template v-if="ability">
            <SegmentedButtons
                :options="operators"
                :model-value="operator"
                label="Compare"
                :disabled="disabled"
                @update:model-value="emit('update', { operator: $event })"
            />

            <ValueInput
                :device="device"
                :ability="ability"
                :model-value="value"
                :disabled="disabled"
                @update:model-value="emit('update', { value: $event })"
            />
        </template>
    </div>
</template>

<style scoped>
.comparison {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.comparison__now {
    font-size: 13px;
    color: var(--md-on-surface-variant);
}

.comparison__now strong {
    color: var(--md-on-surface);
    font-weight: 500;
}
</style>
