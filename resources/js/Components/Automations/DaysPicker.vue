<script setup>
// The days of the week an At block fires on, or a Between block's window opens
// on: one button a day, Monday first. At least one stays picked.
import { WEEKDAYS } from '@/composables/use_automations';

const props = defineProps({
    // ISO weekdays: 1 is Monday
    modelValue: {
        type: Array,
        default: () => [1, 2, 3, 4, 5, 6, 7],
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue']);

const is_picked = (day) => props.modelValue.includes(day.value);

const toggle = (day) => {
    const days = is_picked(day) ? props.modelValue.filter((value) => value !== day.value) : [...props.modelValue, day.value];

    if (days.length) {
        emit('update:modelValue', days.sort());
    }
};
</script>

<template>
    <div class="days nodrag" role="group" aria-label="Days of the week">
        <button
            v-for="day in WEEKDAYS"
            :key="day.value"
            type="button"
            class="days__day"
            :class="{ 'days__day--picked': is_picked(day) }"
            :aria-pressed="is_picked(day)"
            :aria-label="day.label"
            :disabled="disabled"
            @click="toggle(day)"
        >
            {{ day.short }}
        </button>
    </div>
</template>

<style scoped>
.days {
    display: flex;
    justify-content: space-between;
    gap: 4px;
}

.days__day {
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 50%;
    background: var(--md-surface-container-high);
    color: var(--md-on-surface-variant);
    font: inherit;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.days__day:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 1px;
}

.days__day:disabled {
    cursor: default;
}

/* In the block's colour family */
.days__day--picked {
    background: var(--tone-solid);
    color: var(--tone-on-solid);
}
</style>
