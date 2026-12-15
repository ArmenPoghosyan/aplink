<script setup>
// Tall rounded slider, filled from the bottom. Tapping anywhere on it jumps to
// that level and dragging follows the finger. `change` fires once on release.
// Coloured by the --tone-* variables of the surrounding tone-* class.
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

// The icon sits near the bottom, so it needs the dark colour once the fill covers it
const icon_on_fill = computed(() => props.active && percent.value >= 16);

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
        ref="track"
        class="pill-slider"
        :class="{
            'pill-slider--active': active,
            'pill-slider--dragging': dragging,
            'pill-slider--disabled': disabled,
            'pill-slider--compact': compact,
        }"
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
        <q-icon
            v-if="icon"
            :name="icon"
            size="28px"
            class="pill-slider__icon"
            :class="{ 'pill-slider__icon--on-fill': icon_on_fill }"
        />
    </div>
</template>

<style scoped>
.pill-slider {
    position: relative;
    width: 128px;
    height: min(44vh, 340px);
    min-height: 220px;
    border-radius: 40px;
    overflow: hidden;
    background: var(--md-surface-container-highest);
    cursor: pointer;
    user-select: none;
    touch-action: none;
    -webkit-tap-highlight-color: transparent;
    transition: box-shadow 0.3s ease;
}

.pill-slider--compact {
    height: min(30vh, 240px);
    min-height: 180px;
}

.pill-slider--active {
    box-shadow: 0 24px 60px -24px var(--tone-solid);
}

.pill-slider:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 4px;
}

/* Neutral while the device is off, its colour once it's on */
.pill-slider__fill {
    position: absolute;
    inset: auto 0 0 0;
    background: color-mix(in srgb, var(--md-on-surface) 14%, transparent);
    transition: height 0.2s cubic-bezier(0.2, 0, 0, 1);
}

.pill-slider--active .pill-slider__fill {
    background: linear-gradient(to top, var(--tone-solid), color-mix(in srgb, var(--tone-solid) 62%, #ffffff));
}

.pill-slider--dragging .pill-slider__fill {
    transition: none;
}

.pill-slider--disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

.pill-slider__icon {
    position: absolute;
    bottom: 24px;
    left: 50%;
    transform: translateX(-50%);
    color: var(--md-on-surface-variant);
    pointer-events: none;
}

.pill-slider__icon--on-fill {
    color: var(--tone-on-solid);
}
</style>
