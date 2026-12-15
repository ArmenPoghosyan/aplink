<script setup>
// A device as a wide tile. Tapping a device that switches turns it on or off,
// its arrow opens all of its controls, and a sideways drag sets its slider
// level (e.g. brightness), shown as a fill. Any other device opens its
// controls when tapped.
import { computed, ref } from 'vue';
import {
    can_control,
    device_readings,
    find_control,
    is_active,
    is_on,
    reading_text,
    slider_changes,
    status_text,
    tone_style,
} from '@/composables/use_devices';

const props = defineProps({
    device: {
        type: Object,
        required: true,
    },
    abilities: {
        type: Object,
        required: true,
    },
    device_type: {
        type: Object,
        default: () => ({ name: 'Device', icon: 'sym_r_devices', tone: 'cyan' }),
    },
});

const emit = defineEmits(['open', 'set-state']);

const tile = ref(null);

const toggle = computed(() => find_control(props.device, props.abilities, 'toggle'));
const slider = computed(() => find_control(props.device, props.abilities, 'slider'));
const controllable = computed(() => can_control(props.device));
const switchable = computed(() => Boolean(toggle.value) && controllable.value);
const on = computed(() => is_on(props.device, props.abilities));
const active = computed(() => props.device.is_online && is_active(props.device, props.abilities));

// A device that only measures, like a sensor, is tinted while it reports
const readings = computed(() => (props.device.is_online ? device_readings(props.device, props.abilities) : []));
const reporting = computed(() => !toggle.value && readings.value.length > 0);

// The slider level while it's being dragged across the tile
const drag_value = ref(null);

// How much of the tile the fill covers, in percent: all of it for an active
// device without a slider
const fill = computed(() => {
    if (!slider.value) {
        return active.value ? 100 : 0;
    }

    const { min = 0, max = 100 } = slider.value;
    const value = drag_value.value ?? (active.value ? Number(props.device.state[slider.value.field] ?? max) : min);

    return ((value - min) / (max - min)) * 100;
});

const status = computed(() => {
    const unit = slider.value?.control.unit ?? '';

    if (drag_value.value !== null) {
        return `${drag_value.value}${unit}`;
    }

    if (reporting.value) {
        return readings.value.map(reading_text).join(' · ');
    }

    // "On · 70%" for a dimmed device
    if (on.value && slider.value && props.device.state[slider.value.field] !== undefined) {
        return `On · ${props.device.state[slider.value.field]}${unit}`;
    }

    return status_text(props.device, props.abilities) || props.device_type.name;
});

const main_label = computed(() => {
    if (switchable.value) {
        return `${props.device.name}, ${status.value}. Turn ${on.value ? 'off' : 'on'}`;
    }

    return `${props.device.name}, ${status.value}. Open controls`;
});

// Sideways drag. Vertical movement is left to the page so it still scrolls.
let gesture = null;
let suppress_click = false;

const on_pointerdown = (event) => {
    if (!slider.value || !controllable.value || event.button !== 0) {
        return;
    }

    gesture = {
        x: event.clientX,
        y: event.clientY,
        width: tile.value.offsetWidth,
        // From the current level, or from the bottom when the device is off
        start: active.value ? Number(props.device.state[slider.value.field] ?? slider.value.max) : (slider.value.min ?? 0),
        dragging: false,
    };
};

const on_pointermove = (event) => {
    if (!gesture) {
        return;
    }

    const distance = event.clientX - gesture.x;

    if (!gesture.dragging) {
        if (Math.abs(distance) < 8 || Math.abs(distance) < Math.abs(event.clientY - gesture.y)) {
            return;
        }

        gesture.dragging = true;
        tile.value.setPointerCapture(event.pointerId);
    }

    const { min = 0, max = 100 } = slider.value;
    const value = gesture.start + (distance / gesture.width) * (max - min);

    drag_value.value = Math.min(max, Math.max(min, Math.round(value)));
};

const on_pointerup = () => {
    if (gesture?.dragging) {
        // The click that follows the drag shouldn't switch the device
        suppress_click = true;
        setTimeout(() => (suppress_click = false));

        emit('set-state', slider_changes(props.device, props.abilities, slider.value, drag_value.value));
    }

    gesture = null;
    drag_value.value = null;
};

const on_pointercancel = () => {
    gesture = null;
    drag_value.value = null;
};

const on_main_click = () => {
    if (suppress_click) {
        return;
    }

    if (switchable.value) {
        emit('set-state', { [toggle.value.field]: !on.value });
    } else {
        emit('open');
    }
};
</script>

<template>
    <div
        ref="tile"
        class="device-tile"
        :class="[
            `tone-${device_type.tone ?? 'cyan'}`,
            {
                'device-tile--active': active,
                'device-tile--reporting': reporting,
                'device-tile--dragging': drag_value !== null,
                'device-tile--offline': !device.is_online,
            },
        ]"
        :style="tone_style(device, abilities)"
        @pointerdown="on_pointerdown"
        @pointermove="on_pointermove"
        @pointerup="on_pointerup"
        @pointercancel="on_pointercancel"
    >
        <div v-if="active || drag_value !== null" class="device-tile__fill" :style="{ width: `${fill}%` }" />

        <button
            type="button"
            class="device-tile__main"
            :aria-label="main_label"
            :aria-pressed="switchable ? on : undefined"
            @click="on_main_click"
        >
            <q-icon :name="device_type.icon" size="28px" class="device-tile__icon" />
            <span class="device-tile__text">
                <span class="device-tile__name ellipsis">{{ device.name }}</span>
                <span class="device-tile__status ellipsis">{{ status }}</span>
            </span>
        </button>

        <button
            v-if="switchable"
            type="button"
            class="device-tile__more"
            :aria-label="`Open ${device.name} controls`"
            @click="emit('open')"
            @pointerdown.stop
        >
            <q-icon name="sym_r_expand_more" size="24px" />
        </button>
    </div>
</template>

<style scoped>
.device-tile {
    position: relative;
    display: flex;
    align-items: center;
    min-height: 96px;
    border-radius: 36px;
    background: var(--md-tile);
    color: var(--md-on-surface);
    overflow: hidden;
    user-select: none;
    touch-action: pan-y;
    -webkit-tap-highlight-color: transparent;
    transition:
        background-color 0.25s ease,
        color 0.25s ease,
        transform 0.15s cubic-bezier(0.2, 0, 0, 1);
}

.device-tile:active:not(.device-tile--dragging) {
    transform: scale(0.98);
}

/* On: a dimmer tint, filled up to the slider level */
.device-tile--active {
    background: color-mix(in srgb, var(--tone-container) 45%, var(--md-tile));
    color: var(--tone-on-container);
}

.device-tile--reporting {
    background: var(--tone-container);
    color: var(--tone-on-container);
}

.device-tile__fill {
    position: absolute;
    inset: 0 auto 0 0;
    background: var(--tone-container);
    transition: width 0.25s cubic-bezier(0.2, 0, 0, 1);
    pointer-events: none;
}

.device-tile--dragging .device-tile__fill {
    transition: none;
}

.device-tile__main {
    position: relative;
    flex: 1;
    min-width: 0;
    align-self: stretch;
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 0 12px 0 24px;
    border: 0;
    border-radius: inherit;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.device-tile__main:hover {
    background: color-mix(in srgb, currentColor 6%, transparent);
}

.device-tile__main:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.device-tile__icon {
    flex: none;
}

.device-tile--active .device-tile__icon,
.device-tile--reporting .device-tile__icon {
    color: var(--tone-solid);
}

.device-tile__text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.device-tile__name {
    font-size: 16px;
    font-weight: 500;
    line-height: 1.3;
}

.device-tile__status {
    margin-top: 2px;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.3;
    opacity: 0.8;
}

.device-tile--offline .device-tile__main {
    opacity: 0.45;
}

.device-tile__more {
    position: relative;
    flex: none;
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    margin-right: 20px;
    border: 0;
    border-radius: 50%;
    background: var(--md-surface);
    color: var(--md-on-surface);
    cursor: pointer;
    transition: box-shadow 0.2s ease;
}

.device-tile__more:hover {
    box-shadow: 0 0 0 4px color-mix(in srgb, var(--md-surface) 50%, transparent);
}

.device-tile__more:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}
</style>
