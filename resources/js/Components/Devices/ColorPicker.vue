<script setup>
// A light's colour on one big disc: any colour on the colour wheel, or a white
// on the temperature disc. Tapping jumps there, dragging follows the finger and
// `change` fires once on release, with the colour as 0xRRGGBB.
import { computed, onBeforeUnmount, ref } from 'vue';
import { int_to_hex } from '@/composables/use_devices';
import {
    TEMPERATURE_MAX,
    TEMPERATURE_MIN,
    TEMPERATURE_STEP,
    color_name,
    hs_to_rgb,
    kelvin_to_rgb,
    rgb_to_hs,
    rgb_to_kelvin,
} from '@/composables/use_color';

const props = defineProps({
    // null until the light has a colour
    value: {
        type: Number,
        default: null,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['change']);

const tabs = [
    { key: 'color', label: 'Color', icon: 'sym_r_palette' },
    { key: 'temperature', label: 'Temperature', icon: 'sym_r_wb_incandescent' },
];

// A white opens on the temperature disc
const tab = ref(props.value !== null && rgb_to_kelvin(props.value) !== null ? 'temperature' : 'color');

const disc = ref(null);
const dragging = ref(false);

// Where the thumb is being moved to, from -1 to 1 across the disc
const moving = ref(null);
let keyboard_timer = null;

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

// The colour wheel goes round from red at the top and gets paler towards its middle
const RADIANS = Math.PI / 180;

const wheel_point = (hue, saturation) => ({
    x: Math.sin(hue * RADIANS) * saturation,
    y: -Math.cos(hue * RADIANS) * saturation,
});

const wheel_hue = ({ x, y }) => (Math.atan2(x, -y) / RADIANS + 360) % 360;
const wheel_saturation = ({ x, y }) => Math.min(1, Math.hypot(x, y));

// The temperature disc goes from cool at the top to warm at the bottom, spread
// evenly in mireds (a million over the kelvins): that's how far apart whites
// look, so the warm ones get more room than the cool ones that all look alike
const MIRED_TOP = 1e6 / TEMPERATURE_MAX;
const MIRED_BOTTOM = 1e6 / TEMPERATURE_MIN;

// From 0 at the top to 1 at the bottom
const kelvin_at = (fraction) => 1e6 / (MIRED_TOP + fraction * (MIRED_BOTTOM - MIRED_TOP));

const temperature_point = (kelvin) => ({
    x: 0,
    y: ((1e6 / kelvin - MIRED_TOP) / (MIRED_BOTTOM - MIRED_TOP)) * 2 - 1,
});

const temperature_at = ({ y }) => Math.round(kelvin_at((y + 1) / 2) / TEMPERATURE_STEP) * TEMPERATURE_STEP;

// Painted in the colours the light really shows at each height
const temperature_gradient = `linear-gradient(to bottom, ${Array.from({ length: 9 }, (_, i) => {
    return `${int_to_hex(kelvin_to_rgb(kelvin_at(i / 8)))} ${(i / 8) * 100}%`;
}).join(', ')})`;

const color_at = (point) =>
    tab.value === 'color' ? hs_to_rgb(wheel_hue(point), wheel_saturation(point)) : kelvin_to_rgb(temperature_at(point));

// On the light's colour, or where it's being moved to. A colour has no place on
// the temperature disc, so there the thumb waits to be tapped.
const thumb = computed(() => {
    if (moving.value) {
        return moving.value;
    }

    if (props.value === null) {
        return null;
    }

    if (tab.value === 'color') {
        const { hue, saturation } = rgb_to_hs(props.value);

        return wheel_point(hue, saturation);
    }

    const kelvin = rgb_to_kelvin(props.value);

    return kelvin === null ? null : temperature_point(kelvin);
});

const picked = computed(() => (moving.value ? color_at(moving.value) : props.value));
const picked_name = computed(() => (picked.value === null ? 'Pick a color' : color_name(picked.value)));

// For screen readers: the hue round the wheel, or the temperature
const aria = computed(() => {
    if (tab.value === 'color') {
        return { label: 'Color', min: 0, max: 360, now: thumb.value ? Math.round(wheel_hue(thumb.value)) : undefined };
    }

    return {
        label: 'Color temperature',
        min: TEMPERATURE_MIN,
        max: TEMPERATURE_MAX,
        now: thumb.value ? temperature_at(thumb.value) : undefined,
    };
});

const point_at = (event) => {
    const rect = disc.value.getBoundingClientRect();
    const radius = rect.width / 2;
    const x = (event.clientX - rect.left) / radius - 1;
    const y = (event.clientY - rect.top) / radius - 1;

    if (tab.value === 'temperature') {
        return { x: 0, y: clamp(y, -1, 1) };
    }

    // Past the edge, the colour at the edge
    const distance = Math.hypot(x, y);

    return distance > 1 ? { x: x / distance, y: y / distance } : { x, y };
};

const release = () => {
    if (!moving.value) {
        return;
    }

    emit('change', color_at(moving.value));
    moving.value = null;
};

const on_pointerdown = (event) => {
    if (props.disabled) {
        return;
    }

    dragging.value = true;
    disc.value.setPointerCapture(event.pointerId);
    moving.value = point_at(event);
};

const on_pointermove = (event) => {
    if (dragging.value) {
        moving.value = point_at(event);
    }
};

const on_pointerup = () => {
    if (!dragging.value) {
        return;
    }

    dragging.value = false;
    release();
};

// Round the wheel with left and right and towards its edge with up and down;
// warmer and cooler on the temperature disc
const nudged = (key) => {
    const current = thumb.value ?? { x: 0, y: 0 };

    if (tab.value === 'temperature') {
        const step = { ArrowUp: 1, ArrowRight: 1, ArrowDown: -1, ArrowLeft: -1 }[key];

        if (!step) {
            return null;
        }

        return temperature_point(
            clamp(temperature_at(current) + step * TEMPERATURE_STEP, TEMPERATURE_MIN, TEMPERATURE_MAX),
        );
    }

    const [hue_step, saturation_step] = { ArrowLeft: [-5, 0], ArrowRight: [5, 0], ArrowUp: [0, 0.05], ArrowDown: [0, -0.05] }[key] ?? [];

    if (hue_step === undefined) {
        return null;
    }

    return wheel_point(wheel_hue(current) + hue_step, clamp(wheel_saturation(current) + saturation_step, 0, 1));
};

const on_keydown = (event) => {
    const point = props.disabled ? null : nudged(event.key);

    if (!point) {
        return;
    }

    event.preventDefault();
    moving.value = point;

    // Holding a key down shouldn't send a command for every step
    clearTimeout(keyboard_timer);
    keyboard_timer = setTimeout(release, 400);
};

onBeforeUnmount(() => clearTimeout(keyboard_timer));
</script>

<template>
    <div class="color-picker">
        <div class="color-picker__tabs" role="tablist" aria-label="Color or white">
            <button
                v-for="option in tabs"
                :key="option.key"
                type="button"
                role="tab"
                class="color-picker__tab"
                :class="{ 'color-picker__tab--selected': tab === option.key }"
                :aria-selected="tab === option.key"
                @click="tab = option.key"
            >
                <q-icon :name="option.icon" size="20px" />
                {{ option.label }}
            </button>
        </div>

        <div class="md-title text-center">{{ picked_name }}</div>

        <div
            ref="disc"
            class="color-picker__disc"
            :class="{
                'color-picker__disc--wheel': tab === 'color',
                'color-picker__disc--moving': moving,
                'color-picker__disc--disabled': disabled,
            }"
            :style="tab === 'temperature' ? { background: temperature_gradient } : null"
            role="slider"
            :aria-label="aria.label"
            :aria-valuemin="aria.min"
            :aria-valuemax="aria.max"
            :aria-valuenow="aria.now"
            :aria-valuetext="picked_name"
            :aria-disabled="disabled"
            :tabindex="disabled ? -1 : 0"
            @pointerdown="on_pointerdown"
            @pointermove="on_pointermove"
            @pointerup="on_pointerup"
            @pointercancel="on_pointerup"
            @keydown="on_keydown"
        >
            <div
                v-if="thumb"
                class="color-picker__thumb"
                :style="{ left: `${50 + thumb.x * 50}%`, top: `${50 + thumb.y * 50}%`, background: int_to_hex(picked) }"
            />
        </div>
    </div>
</template>

<style scoped>
.color-picker {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 24px;
    width: 100%;
}

.color-picker__tabs {
    display: flex;
    gap: 4px;
    padding: 4px;
    border-radius: 999px;
    background: var(--md-surface-container-highest);
}

.color-picker__tab {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 40px;
    padding: 0 18px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: var(--md-on-surface-variant);
    font: inherit;
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color 0.2s ease,
        color 0.2s ease;
}

.color-picker__tab:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.color-picker__tab--selected {
    background: var(--md-secondary-container);
    color: var(--md-on-secondary-container);
}

/* Room around it for the thumb, which sits on the edge for the strongest colours */
.color-picker__disc {
    position: relative;
    width: min(calc(100% - 32px), 360px);
    aspect-ratio: 1;
    border-radius: 50%;
    box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--md-on-surface) 10%, transparent);
    cursor: pointer;
    user-select: none;
    touch-action: none;
    -webkit-tap-highlight-color: transparent;
}

.color-picker__disc--wheel {
    background:
        radial-gradient(circle closest-side, #ffffff, rgb(255 255 255 / 0)),
        conic-gradient(#ff0000, #ffff00, #00ff00, #00ffff, #0000ff, #ff00ff, #ff0000);
}

.color-picker__disc:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 6px;
}

.color-picker__disc--disabled {
    cursor: not-allowed;
    opacity: 0.4;
}

.color-picker__thumb {
    position: absolute;
    width: 52px;
    height: 52px;
    border: 4px solid #ffffff;
    border-radius: 50%;
    box-shadow: 0 4px 14px rgb(0 0 0 / 0.35);
    transform: translate(-50%, -50%);
    pointer-events: none;
    transition:
        left 0.2s cubic-bezier(0.2, 0, 0, 1),
        top 0.2s cubic-bezier(0.2, 0, 0, 1),
        transform 0.15s ease;
}

/* Follows the finger without lag, a little bigger so it shows past it */
.color-picker__disc--moving .color-picker__thumb {
    transform: translate(-50%, -50%) scale(1.15);
    transition: transform 0.15s ease;
}
</style>
