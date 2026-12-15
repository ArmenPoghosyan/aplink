<script setup>
// One mode of a device, e.g. a light's speed or effect, as a card. A few
// settings are a row of big buttons. A long list, like the effects, shows the
// chosen one with arrows to step through them; tapping it asks to `browse` all.
import { computed } from 'vue';

const props = defineProps({
    // [{ value, label }], in order
    options: {
        type: Array,
        required: true,
    },
    value: {
        type: Number,
        default: null,
    },
    label: {
        type: String,
        default: '',
    },
    icon: {
        type: String,
        default: '',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['change', 'browse']);

const many = computed(() => props.options.length > 5);
const index = computed(() => props.options.findIndex((option) => option.value === props.value));
const current = computed(() => props.options[index.value]?.label ?? 'None');

const pick = (value) => {
    if (value !== props.value) {
        emit('change', value);
    }
};

// The next or previous setting, round the end of the list
const step = (direction) => {
    const count = props.options.length;
    const from = index.value === -1 ? (direction > 0 ? -1 : 0) : index.value;

    pick(props.options[(from + direction + count) % count].value);
};
</script>

<template>
    <section class="mode-card" :aria-label="label">
        <header class="mode-card__header">
            <q-icon v-if="icon" :name="icon" size="20px" class="mode-card__icon" />
            <span>{{ label }}</span>
        </header>

        <!-- A long list: the chosen one, stepped through with the arrows -->
        <div v-if="many" class="mode-stepper">
            <button
                type="button"
                class="mode-stepper__step"
                :disabled="disabled"
                :aria-label="`Previous ${label.toLowerCase()}`"
                @click="step(-1)"
            >
                <q-icon name="sym_r_chevron_left" size="28px" />
            </button>

            <button type="button" class="mode-stepper__current" @click="emit('browse')">
                <span class="mode-stepper__name ellipsis">{{ current }}</span>
                <span class="mode-stepper__hint">
                    {{ index === -1 ? 'Show all' : `${index + 1} of ${options.length} · Show all` }}
                </span>
            </button>

            <button
                type="button"
                class="mode-stepper__step"
                :disabled="disabled"
                :aria-label="`Next ${label.toLowerCase()}`"
                @click="step(1)"
            >
                <q-icon name="sym_r_chevron_right" size="28px" />
            </button>
        </div>

        <!-- A few settings share the width -->
        <div v-else class="mode-segments" role="radiogroup" :aria-label="label">
            <button
                v-for="option in options"
                :key="option.value"
                type="button"
                role="radio"
                class="mode-segments__option"
                :class="{ 'mode-segments__option--selected': option.value === value }"
                :aria-checked="option.value === value"
                :disabled="disabled"
                @click="pick(option.value)"
            >
                {{ option.label }}
            </button>
        </div>
    </section>
</template>

<style scoped>
.mode-card {
    width: 100%;
    padding: 16px;
    border-radius: 24px;
    background: var(--md-surface-container-low);
}

:global(.body--dark) .mode-card {
    background: var(--md-surface-container-high);
}

.mode-card__header {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 12px;
    font-weight: 500;
}

.mode-card__icon {
    color: var(--tone-solid);
}

/* Shared by the arrows, the chosen setting and the segments */
.mode-stepper__step,
.mode-stepper__current,
.mode-segments__option {
    border: 0;
    background: var(--md-surface);
    color: var(--md-on-surface);
    font: inherit;
    cursor: pointer;
    transition:
        background-color 0.2s ease,
        color 0.2s ease;
}

:global(.body--dark) .mode-stepper__step,
:global(.body--dark) .mode-stepper__current,
:global(.body--dark) .mode-segments__option {
    background: var(--md-surface-container-highest);
}

.mode-stepper__step:focus-visible,
.mode-stepper__current:focus-visible,
.mode-segments__option:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

/* A light wash over whatever the background is */
.mode-stepper__step:hover:not(:disabled),
.mode-stepper__current:hover,
.mode-segments__option:hover:not(:disabled):not(.mode-segments__option--selected) {
    box-shadow: inset 0 0 0 100px color-mix(in srgb, var(--md-on-surface) 6%, transparent);
}

.mode-stepper__step:disabled,
.mode-segments__option:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

.mode-stepper {
    display: flex;
    align-items: stretch;
    gap: 6px;
}

.mode-stepper__step {
    display: grid;
    place-items: center;
    flex: none;
    width: 52px;
    border-radius: 26px;
}

.mode-stepper__current {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    flex: 1;
    min-width: 0;
    min-height: 68px;
    padding: 8px 12px;
    border-radius: 26px;
}

.mode-stepper__name {
    max-width: 100%;
    font-size: 20px;
    line-height: 1.3;
}

.mode-stepper__hint {
    font-size: 12px;
    color: var(--md-on-surface-variant);
}

.mode-segments {
    display: grid;
    grid-auto-columns: minmax(0, 1fr);
    grid-auto-flow: column;
    gap: 6px;
}

.mode-segments__option {
    height: 52px;
    padding: 0 8px;
    border-radius: 26px;
    font-size: 14px;
    font-weight: 500;
}

/* In the device's colour */
.mode-segments__option--selected,
:global(.body--dark) .mode-segments__option--selected {
    background: var(--tone-solid);
    color: var(--tone-on-solid);
}
</style>
