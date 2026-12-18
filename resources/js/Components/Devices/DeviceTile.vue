<script setup>
// A device as a wide tile. Tapping a device that switches turns it on or off,
// its arrow opens all of its controls, and a sideways drag sets its slider
// level (e.g. brightness), shown as a fill. Any other device opens its
// controls when tapped. Holding it still is a `long-press`: the page opens its
// controls, or picks it up to move it.
import { computed, onBeforeUnmount, ref } from 'vue';
import { useStore } from 'vuex';
import {
    can_control,
    device_readings,
    find_control,
    is_active,
    is_on,
    reading_text,
    running_effect,
    slider_changes,
    status_text,
    tone_of,
    tone_style,
} from '@/composables/use_devices';

const props = defineProps({
    device: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['open', 'long-press']);

const store = useStore();

const abilities = computed(() => store.state.catalog.abilities);
const device_type = computed(() => store.getters['catalog/type_of'](props.device));

const set_state = (changes) => store.dispatch('devices/set_state', { uuid: props.device.uuid, changes });

const tile = ref(null);

const toggle = computed(() => find_control(props.device, abilities.value, 'toggle'));
const slider = computed(() => find_control(props.device, abilities.value, 'slider'));
const controllable = computed(() => can_control(props.device));
const switchable = computed(() => Boolean(toggle.value) && controllable.value);
const on = computed(() => is_on(props.device, abilities.value));
const active = computed(() => props.device.is_online && is_active(props.device, abilities.value));

// A device that only measures, like a sensor, is tinted while it reports
const readings = computed(() => (props.device.is_online ? device_readings(props.device, abilities.value) : []));
const reporting = computed(() => !toggle.value && readings.value.length > 0);

// A light running an effect isn't one colour, so its tile shows many instead
const effect = computed(() => (props.device.is_online ? running_effect(props.device, abilities.value) : null));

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

// An effect's colours span the whole tile, so the fill lines up with the
// dimmer ones behind it
const fill_style = computed(() => ({
    width: `${fill.value}%`,
    backgroundSize: effect.value && fill.value > 0 ? `${10000 / fill.value}% 100%` : undefined,
}));

const status = computed(() => {
    const unit = slider.value?.control.unit ?? '';

    if (drag_value.value !== null) {
        return `${drag_value.value}${unit}`;
    }

    if (reporting.value) {
        return readings.value.map(reading_text).join(' · ');
    }

    // "On · 70%" for a dimmed device, "Rainbow · 70%" while it runs an effect
    const state_word = effect.value?.label ?? 'On';

    if (on.value && slider.value && props.device.state[slider.value.field] !== undefined) {
        return `${state_word} · ${props.device.state[slider.value.field]}${unit}`;
    }

    if (on.value && effect.value) {
        return effect.value.label;
    }

    return status_text(props.device, abilities.value) || device_type.value.name;
});

const main_label = computed(() => {
    if (switchable.value) {
        return `${props.device.name}, ${status.value}. Turn ${on.value ? 'off' : 'on'}`;
    }

    return `${props.device.name}, ${status.value}. Open controls`;
});

// The click that ends a drag or a long press shouldn't switch the device
let suppress_click = false;

const suppress_next_click = () => {
    const release = () => setTimeout(() => (suppress_click = false));

    suppress_click = true;

    // A touch the browser took over ends without a pointerup
    window.addEventListener('pointerup', release, { once: true });
    window.addEventListener('touchend', release, { once: true });
};

// Long press: held still for a moment
const LONG_PRESS_MS = 450;
let press = null;

const end_press = () => {
    clearTimeout(press?.timer);
    press = null;
};

const start_press = (event) => {
    press = {
        x: event.clientX,
        y: event.clientY,
        timer: setTimeout(() => {
            const { x, y } = press;

            end_press();
            end_gesture();
            suppress_next_click();
            navigator.vibrate?.(10);
            emit('long-press', x, y);
        }, LONG_PRESS_MS),
    };
};

onBeforeUnmount(end_press);

// Sideways drag. Vertical movement is left to the page so it still scrolls.
let gesture = null;

const end_gesture = () => {
    gesture = null;
    drag_value.value = null;
};

const on_pointerdown = (event) => {
    if (event.button !== 0) {
        return;
    }

    start_press(event);

    if (!slider.value || !controllable.value) {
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
    // Moving is not holding still
    if (press && Math.hypot(event.clientX - press.x, event.clientY - press.y) > 8) {
        end_press();
    }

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
    end_press();

    if (gesture?.dragging) {
        suppress_click = true;
        setTimeout(() => (suppress_click = false));

        set_state(slider_changes(props.device, abilities.value, slider.value, drag_value.value));
    }

    end_gesture();
};

const on_pointercancel = () => {
    end_press();
    end_gesture();
};

const on_main_click = () => {
    if (suppress_click) {
        return;
    }

    if (switchable.value) {
        set_state({ [toggle.value.field]: !on.value });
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
            `tone-${tone_of(device, device_type)}`,
            {
                'device-tile--active': active,
                'device-tile--effect': effect,
                'device-tile--reporting': reporting,
                'device-tile--dragging': drag_value !== null,
                'device-tile--offline': !device.is_online,
            },
        ]"
        :style="effect ? {} : tone_style(device, abilities)"
        @pointerdown="on_pointerdown"
        @pointermove="on_pointermove"
        @pointerup="on_pointerup"
        @pointercancel="on_pointercancel"
        @contextmenu.prevent
    >
        <div v-if="active || drag_value !== null" class="device-tile__fill" :style="fill_style" />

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
    height: 100%;
    border-radius: 36px;
    background: var(--md-tile);
    color: var(--md-on-surface);
    overflow: hidden;
    user-select: none;
    touch-action: pan-y;
    -webkit-tap-highlight-color: transparent;
    -webkit-touch-callout: none;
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

/* Running an effect: many colours instead of one, as dim as a coloured light's */
.device-tile--effect {
    --spectrum-rose: #e5487a;
    --spectrum-amber: #f2a900;
    --spectrum-green: #22a06b;
    --spectrum-cyan: #0e9fb8;
    --spectrum-violet: #7c5cfa;
}

.device-tile--active.device-tile--effect {
    background: linear-gradient(
        90deg,
        color-mix(in srgb, var(--spectrum-rose) 14%, var(--md-tile)),
        color-mix(in srgb, var(--spectrum-amber) 14%, var(--md-tile)),
        color-mix(in srgb, var(--spectrum-green) 14%, var(--md-tile)),
        color-mix(in srgb, var(--spectrum-cyan) 14%, var(--md-tile)),
        color-mix(in srgb, var(--spectrum-violet) 14%, var(--md-tile))
    );
    color: var(--md-on-surface);
}

.device-tile--effect .device-tile__fill {
    background: linear-gradient(
        90deg,
        color-mix(in srgb, var(--spectrum-rose) 30%, var(--md-tile)),
        color-mix(in srgb, var(--spectrum-amber) 30%, var(--md-tile)),
        color-mix(in srgb, var(--spectrum-green) 30%, var(--md-tile)),
        color-mix(in srgb, var(--spectrum-cyan) 30%, var(--md-tile)),
        color-mix(in srgb, var(--spectrum-violet) 30%, var(--md-tile))
    );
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

@media (max-width: 599.98px) {
    .device-tile {
        border-radius: 28px;
    }
}

/* As much as fits its place on the grid (Homes/TileGrid.vue), as the app's
   TileFrame.js: wide, the icon, the name and the arrow in a row */

/* Narrow, or tall: the icon and the arrow on top, the name under them */
@container tile (max-width: 279px) or (min-height: 160px) {
    .device-tile {
        align-items: stretch;
    }

    .device-tile__main {
        flex-direction: column;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 16px;
    }

    .device-tile__text {
        max-width: 100%;
    }

    .device-tile__name {
        font-size: 15px;
    }

    .device-tile__status {
        font-size: 13px;
    }

    .device-tile__more {
        position: absolute;
        top: 12px;
        right: 12px;
        width: 36px;
        height: 36px;
        margin: 0;
    }
}

/* Three cells tall or more: all of it bigger. q-icon's size is set inline. */
@container tile (min-height: 160px) {
    .device-tile__main {
        padding: 20px;
    }

    .device-tile__icon {
        font-size: 36px !important;
    }

    .device-tile__name {
        font-size: 18px;
    }

    .device-tile__status {
        font-size: 15px;
    }

    .device-tile__more {
        top: 16px;
        right: 16px;
    }
}

/* A cell wide: the icon over the name, no room for the arrow */
@container tile (max-width: 120px) {
    .device-tile__main {
        gap: 8px;
        padding: 12px;
    }

    .device-tile__more {
        display: none;
    }
}

/* A cell tall: the icon beside the name, and the arrow at the end where it fits */
@container tile (max-height: 64px) {
    .device-tile {
        align-items: center;
    }

    .device-tile__main {
        flex-direction: row;
        align-items: center;
        justify-content: flex-start;
        gap: 12px;
        padding: 0 12px 0 16px;
    }

    .device-tile__icon {
        font-size: 24px !important;
    }

    .device-tile__more {
        position: relative;
        top: auto;
        right: auto;
        width: 32px;
        height: 32px;
        margin-right: 12px;
    }
}

@container tile (max-height: 64px) and (max-width: 219px) {
    .device-tile__more {
        display: none;
    }
}

/* A cell alone: the icon */
@container tile (max-height: 64px) and (max-width: 120px) {
    .device-tile__main {
        justify-content: center;
        padding: 0;
    }

    .device-tile__text {
        display: none;
    }
}
</style>
