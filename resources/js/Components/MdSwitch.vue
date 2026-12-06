<script setup>
// Material 3 switch: wide track, the thumb grows and shows a check when on
defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    label: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <button
        type="button"
        role="switch"
        class="md-switch"
        :class="{ 'md-switch--on': modelValue }"
        :aria-checked="modelValue"
        :aria-label="label || undefined"
        :disabled="disabled"
        @click="emit('update:modelValue', !modelValue)"
    >
        <span class="md-switch__thumb">
            <q-icon v-if="modelValue" name="sym_r_check" size="16px" />
        </span>
    </button>
</template>

<style scoped>
.md-switch {
    position: relative;
    flex: none;
    width: 52px;
    height: 32px;
    padding: 0;
    border-radius: 16px;
    border: 2px solid var(--md-outline);
    background: var(--md-surface-container-highest);
    cursor: pointer;
    transition:
        background-color 0.2s ease,
        border-color 0.2s ease;
}

.md-switch:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.md-switch:disabled {
    cursor: not-allowed;
    opacity: 0.38;
}

.md-switch__thumb {
    position: absolute;
    top: 50%;
    left: 6px;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: var(--md-outline);
    color: var(--md-on-primary-container);
    transform: translateY(-50%);
    transition:
        left 0.2s cubic-bezier(0.2, 0, 0, 1),
        width 0.2s ease,
        height 0.2s ease,
        background-color 0.2s ease;
}

.md-switch--on {
    border-color: var(--md-primary);
    background: var(--md-primary);
}

.md-switch--on .md-switch__thumb {
    left: 22px;
    width: 24px;
    height: 24px;
    background: var(--md-on-primary);
    color: var(--md-primary);
}
</style>
