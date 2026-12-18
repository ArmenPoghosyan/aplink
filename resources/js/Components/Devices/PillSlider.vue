<script setup>
// Tall rounded slider, filled from the bottom, as Google Home's brightness: a
// soft fill in the device's colour with its icon under it. While it's dragged,
// a line marks the fill's edge and a bubble beside it shows the level.
// Tapping anywhere on it jumps to that level and dragging follows the finger.
// `change` fires once on release. Coloured by the --tone-* variables of the
// surrounding tone-* class (a light's own colour, when it has one).
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    modelValue: {
        type: Number,
        default: 0,
    },
    min: {
        type: Number,
        default: 0,
    },
    max: {
        type: Number,
        default: 100,
    },
    // A switched-off device keeps its level, shown dimmed
    active: {
        type: Boolean,
        default: true,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    icon: {
        type: String,
        default: '',
    },
    label: {
        type: String,
        default: '',
    },
    // After the level in the bubble, e.g. "%"
    unit: {
        type: String,
        default: '',
    },
    // Shorter, to leave room for other controls under it
    compact: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue', 'change']);

const track = ref(null);
const value = ref(props.modelValue);
const dragging = ref(false);
let keyboard_timer = null;

watch(
    () => props.modelValue,
    (model_value) => {
        if (!dragging.value) {
            value.value = model_value;
        }
    },
);

const percent = computed(() => ((value.value - props.min) / (props.max - props.min)) * 100);

// The bubble's middle on the fill's edge, kept beside the pill
const bubble_bottom = computed(() => `clamp(0px, calc(${percent.value}% - 22px), calc(100% - 44px))`);

const clamp = (number) => Math.min(props.max, Math.max(props.min, Math.round(number)));

const value_at = (event) => {
    const rect = track.value.getBoundingClientRect();
    const ratio = 1 - (event.clientY - rect.top) / rect.height;

    return clamp(props.min + ratio * (props.max - props.min));
};

const preview = (new_value) => {
    value.value = new_value;
    emit('update:modelValue', new_value);
};

const on_pointerdown = (event) => {
    if (props.disabled) {
        return;
    }

    dragging.value = true;
    track.value.setPointerCapture(event.pointerId);
    preview(value_at(event));
};

const on_pointermove = (event) => {
    if (dragging.value) {
        preview(value_at(event));
    }
};

const on_pointerup = () => {
    if (!dragging.value) {
        return;
    }

    dragging.value = false;
    emit('change', value.value);
};

const on_keydown = (event) => {
    const step = (props.max - props.min) / 100;
    const steps = {
        ArrowUp: step,
        ArrowRight: step,
        ArrowDown: -step,
        ArrowLeft: -step,
        PageUp: step * 10,
        PageDown: -step * 10,
    };

    let new_value = null;

    if (event.key in steps) {
        new_value = clamp(value.value + steps[event.key]);
    } else if (event.key === 'Home') {
        new_value = props.min;
    } else if (event.key === 'End') {
        new_value = props.max;
    }

    if (new_value === null || props.disabled) {
        return;
    }

    event.preventDefault();
    preview(new_value);

    // Holding a key down shouldn't send a command for every step
    clearTimeout(keyboard_timer);
    keyboard_timer = setTimeout(() => emit('change', value.value), 400);
};

onBeforeUnmount(() => clearTimeout(keyboard_timer));
</script>

<template>
    <div
        class="pill-slider"
        :class="{
            'pill-slider--active': active,
            'pill-slider--dragging': dragging,
            'pill-slider--disabled': disabled,
            'pill-slider--compact': compact,
        }"
    >
        <div
            ref="track"
            class="pill-slider__track"
            role="slider"
            :aria-label="label"
            :aria-valuemin="min"
            :aria-valuemax="max"
            :aria-valuenow="value"
            :aria-disabled="disabled"
            :tabindex="disabled ? -1 : 0"
            @pointerdown="on_pointerdown"
            @pointermove="on_pointermove"
            @pointerup="on_pointerup"
            @pointercancel="on_pointerup"
            @keydown="on_keydown"
        >
            <div class="pill-slider__fill" :style="{ height: `${percent}%` }" />
            <q-icon v-if="icon" :name="icon" size="28px" class="pill-slider__icon" />
        </div>

        <!-- Beside the pill, outside it, while it's dragged -->
        <div class="pill-slider__bubble" :style="{ bottom: bubble_bottom }" aria-hidden="true">{{ value }}{{ unit }}</div>
    </div>
</template>

<style scoped>
/* The pill's size, with the bubble hanging outside it on the left */
.pill-slider {
    position: relative;
    width: 128px;
    height: min(44vh, 340px);
    min-height: 220px;
    user-select: none;
    -webkit-tap-highlight-color: transparent;
}

.pill-slider--compact {
    height: min(30vh, 240px);
    min-height: 180px;
}

/* Neutral while the device is off; on, a hint of its colour */
.pill-slider__track {
    position: absolute;
    inset: 0;
    border: 1px solid var(--md-outline-variant);
    border-radius: 40px;
    overflow: hidden;
    background: var(--md-surface-container-highest);
    cursor: pointer;
    touch-action: none;
    transition: background-color 0.25s ease;
}

.pill-slider--active .pill-slider__track {
    background: color-mix(in srgb, var(--tone-container) 30%, var(--md-surface-container-high));
}

.pill-slider__track:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 4px;
}

/* Neutral while the device is off, its soft colour once it's on */
.pill-slider__fill {
    position: absolute;
    inset: auto 0 0 0;
    background: color-mix(in srgb, var(--md-on-surface) 14%, transparent);
    transition:
        height 0.2s cubic-bezier(0.2, 0, 0, 1),
        background-color 0.25s ease;
}

.pill-slider--active .pill-slider__fill {
    background: var(--tone-container);
}

/* The fill's edge, while it's dragged */
.pill-slider__fill::before {
    content: '';
    position: absolute;
    inset: 0 0 auto 0;
    height: 3px;
    background: var(--tone-solid);
    opacity: 0;
    transition: opacity 0.12s ease;
}

.pill-slider--dragging .pill-slider__fill {
    transition: background-color 0.25s ease;
}

.pill-slider--dragging .pill-slider__fill::before {
    opacity: 1;
}

.pill-slider--disabled {
    opacity: 0.5;
}

.pill-slider--disabled .pill-slider__track {
    cursor: not-allowed;
}

.pill-slider__icon {
    position: absolute;
    bottom: 24px;
    left: 50%;
    transform: translateX(-50%);
    color: var(--md-on-surface-variant);
    pointer-events: none;
    transition: color 0.25s ease;
}

.pill-slider--active .pill-slider__icon {
    color: var(--tone-solid);
}

/* The level, left of the pill with its middle on the fill's edge */
.pill-slider__bubble {
    position: absolute;
    right: calc(100% + 12px);
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 64px;
    height: 44px;
    padding: 0 16px;
    border-radius: 22px;
    background: var(--md-inverse-surface);
    color: var(--md-inverse-on-surface);
    font-size: 16px;
    font-weight: 500;
    white-space: nowrap;
    pointer-events: none;
    opacity: 0;
    transition: opacity 0.12s ease;
}

.pill-slider--dragging .pill-slider__bubble {
    opacity: 1;
}
</style>
