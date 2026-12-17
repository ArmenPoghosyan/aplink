<script setup>
// How long an Every or a Sleep block counts: a number of seconds, minutes or hours
import SegmentedButtons from '@/Components/Automations/SegmentedButtons.vue';
import { UNITS } from '@/composables/use_automations';

defineProps({
    amount: {
        type: Number,
        required: true,
    },
    // seconds, minutes or hours
    unit: {
        type: String,
        required: true,
    },
    // What the number is, e.g. "Every"
    label: {
        type: String,
        required: true,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

// What changed: { amount } or { unit }
const emit = defineEmits(['update']);

// A whole number from 1 to 999. While the field is empty, it keeps the last one.
const set_amount = (text) => {
    const amount = Math.round(Number(text));

    if (text !== '' && text !== null && amount >= 1 && amount <= 999) {
        emit('update', { amount });
    }
};
</script>

<template>
    <div class="duration">
        <q-input
            class="nodrag"
            type="number"
            :model-value="amount"
            min="1"
            max="999"
            :label="label"
            :disable="disabled"
            outlined
            dense
            rounded
            @update:model-value="set_amount"
        />

        <SegmentedButtons
            :options="UNITS"
            :model-value="unit"
            label="Counted in"
            :disabled="disabled"
            @update:model-value="emit('update', { unit: $event })"
        />
    </div>
</template>

<style scoped>
.duration {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
</style>
