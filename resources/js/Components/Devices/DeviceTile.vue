<script setup>
// Google Home style tile. The icon switches the device on and off, the rest of
// the tile opens its controls, and a sideways drag sets the slider level
// (e.g. brightness) right on the tile.
import { computed, ref } from 'vue';
import {
    can_control,
    find_control,
    is_active,
    is_on,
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
    // Shown under the name, e.g. the room when all devices are listed together
    caption: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['open', 'set-state']);

const tile = ref(null);

const toggle = computed(() => find_control(props.device, props.abilities, 'toggle'));
const slider = computed(() => find_control(props.device, props.abilities, 'slider'));
const controllable = computed(() => can_control(props.device));
const active = computed(() => props.device.is_online && is_active(props.device, props.abilities));

// The slider level while it's being dragged across the tile
const drag_value = ref(null);

const slider_value = computed(() => {
    if (drag_value.value !== null) {
        return drag_value.value;
    }

    return active.value ? Number(props.device.state[slider.value.field] ?? slider.value.max) : slider.value.min;
});

const level = computed(() => {
    if (!slider.value) {
        return 0;
    }

    const { min = 0, max = 100 } = slider.value;

    return ((slider_value.value - min) / (max - min)) * 100;
});

const status = computed(() => {
    if (drag_value.value !== null) {
        return `${drag_value.value}${slider.value.control.unit ?? ''}`;
    }

    return [status_text(props.device, props.abilities), props.caption].filter(Boolean).join(' · ');
});

const toggle_label = computed(() => `Turn ${props.device.name} ${is_on(props.device, props.abilities) ? 'off' : 'on'}`);

const on_icon_click = () => {
    if (toggle.value && controllable.value) {
        emit('set-state', { [toggle.value.field]: !is_on(props.device, props.abilities) });
    } else {
        emit('open');
    }
};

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
        start: slider_value.value,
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
        // The click that follows the drag shouldn't open the controls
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

const on_click = () => {
    if (!suppress_click) {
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
                'device-tile--dragging': drag_value !== null,
                'device-tile--offline': !device.is_online,
            },
        ]"
        :style="tone_style(device, abilities)"
        role="button"
        tabindex="0"
        :aria-label="`${device.name}, ${status}. Open controls`"
        @click="on_click"
        @keydown.enter.self="emit('open')"
        @keydown.space.self.prevent="emit('open')"
        @pointerdown="on_pointerdown"
        @pointermove="on_pointermove"
        @pointerup="on_pointerup"
        @pointercancel="on_pointercancel"
    >
        <div
            v-if="slider && (active || drag_value !== null)"
            class="device-tile__level"
            :style="{ width: `${level}%` }"
        />

        <button
            type="button"
            class="device-tile__icon"
            :aria-label="toggle && controllable ? toggle_label : `Open ${device.name}`"
            @click.stop="on_icon_click"
            @pointerdown.stop
        >
            <q-icon :name="device_type.icon" size="24px" />
        </button>

        <div class="device-tile__text">
            <div class="device-tile__name ellipsis">{{ device.name }}</div>
            <div class="device-tile__status ellipsis">{{ status || device_type.name }}</div>
        </div>

        <q-icon v-if="!device.is_online" name="sym_r_cloud_off" size="18px" class="device-tile__badge" />
    </div>
</template>

<style scoped>
.device-tile {
    position: relative;
    display: flex;
    align-items: center;
    gap: 14px;
    min-height: 84px;
    padding: 16px 16px 16px 14px;
    border-radius: 24px;
    background: var(--md-tile);
    color: var(--md-on-surface);
    box-shadow: var(--md-tile-shadow);
    overflow: hidden;
    cursor: pointer;
    user-select: none;
    touch-action: pan-y;
    -webkit-tap-highlight-color: transparent;
    transition:
        background-color 0.25s ease,
        box-shadow 0.25s ease,
        transform 0.15s cubic-bezier(0.2, 0, 0, 1);
}

.device-tile:hover {
    box-shadow:
        var(--md-tile-shadow),
        0 6px 20px -8px rgba(0, 40, 60, 0.18);
}

.device-tile:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.device-tile:active:not(.device-tile--dragging) {
    transform: scale(0.97);
}

.device-tile--active {
    background: var(--tone-container);
    color: var(--tone-on-container);
    box-shadow: 0 12px 28px -14px var(--tone-solid);
}

.device-tile--offline {
    opacity: 0.55;
}

.device-tile__level {
    position: absolute;
    inset: 0 auto 0 0;
    background: color-mix(in srgb, var(--tone-solid) 26%, transparent);
    transition: width 0.25s cubic-bezier(0.2, 0, 0, 1);
    pointer-events: none;
}

.device-tile--dragging .device-tile__level {
    transition: none;
}

.device-tile__icon {
    position: relative;
    flex: none;
    width: 48px;
    height: 48px;
    border: 0;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: var(--md-surface-container-high);
    color: var(--md-on-surface-variant);
    cursor: pointer;
    transition:
        background-color 0.25s ease,
        color 0.25s ease,
        box-shadow 0.25s ease;
}

.device-tile__icon:hover {
    box-shadow: 0 0 0 6px color-mix(in srgb, var(--md-on-surface) 6%, transparent);
}

.device-tile__icon:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.device-tile--active .device-tile__icon {
    background: var(--tone-solid);
    color: var(--tone-on-solid);
    box-shadow: 0 0 18px -2px color-mix(in srgb, var(--tone-solid) 70%, transparent);
}

.device-tile__text {
    position: relative;
    min-width: 0;
    flex: 1;
}

.device-tile__name {
    font-size: 16px;
    font-weight: 700;
    line-height: 1.25;
}

.device-tile__status {
    margin-top: 2px;
    font-size: 13px;
    font-weight: 500;
    line-height: 1.3;
    opacity: 0.75;
}

.device-tile__badge {
    position: relative;
    flex: none;
    opacity: 0.7;
}
</style>
