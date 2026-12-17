<script setup>
// One row of buttons, one of which is picked: a condition's =, ≠, >, <, or
// whether a wait counts seconds, minutes or hours
defineProps({
    // [{ value, label }]
    options: {
        type: Array,
        required: true,
    },
    modelValue: {
        type: [String, Number],
        default: null,
    },
    // What's picked, e.g. "Compare", for screen readers
    label: {
        type: String,
        required: true,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <div class="segmented nodrag" role="radiogroup" :aria-label="label">
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            role="radio"
            class="segmented__button"
            :class="{ 'segmented__button--selected': modelValue === option.value }"
            :aria-checked="modelValue === option.value"
            :disabled="disabled"
            @click="emit('update:modelValue', option.value)"
        >
            {{ option.label }}
        </button>
    </div>
</template>

<style scoped>
.segmented {
    display: flex;
    padding: 3px;
    border-radius: 14px;
    background: var(--md-surface-container-high);
}

.segmented__button {
    flex: 1;
    height: 32px;
    border: 0;
    border-radius: 11px;
    background: transparent;
    color: var(--md-on-surface-variant);
    font: inherit;
    font-size: 15px;
    font-weight: 500;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.segmented__button:hover:not(:disabled) {
    background: color-mix(in srgb, var(--md-on-surface) 6%, transparent);
}

.segmented__button:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.segmented__button:disabled {
    cursor: default;
}

/* In the block's colour family */
.segmented__button--selected,
.segmented__button--selected:hover:not(:disabled) {
    background: var(--tone-solid);
    color: var(--tone-on-solid);
}
</style>
