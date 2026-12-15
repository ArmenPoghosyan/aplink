<script setup>
// A device's controls, built from its abilities, plus its settings (name and
// room) for the people who manage the home. A side sheet on bigger screens and
// a bottom sheet on phones. Its one main control — the level, or the power for
// a device without one — is the big thing in the middle.
import { computed, reactive, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { copyToClipboard, useQuasar } from 'quasar';
import BoardCommands from '@/Components/Boards/BoardCommands.vue';
import ColorPicker from '@/Components/Devices/ColorPicker.vue';
import ModeList from '@/Components/Devices/ModeList.vue';
import ModePicker from '@/Components/Devices/ModePicker.vue';
import PillSlider from '@/Components/Devices/PillSlider.vue';
import {
    can_control,
    device_controls,
    find_control,
    int_to_hex,
    is_active,
    is_on,
    last_seen_text,
    mode_options,
    slider_changes,
    status_text,
    tone_style,
} from '@/composables/use_devices';
import { time_ago } from '@/composables/use_time';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    device: {
        type: Object,
        default: null,
    },
    abilities: {
        type: Object,
        required: true,
    },
    device_types: {
        type: Object,
        required: true,
    },
    rooms: {
        type: Array,
        default: () => [],
    },
    can_manage: {
        type: Boolean,
        default: false,
    },
    // The other devices driven by the same board
    board_devices: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['update:modelValue', 'set-state', 'open-device']);

const $q = useQuasar();

// controls, color (the big colour picker), mode (every setting of one mode) or settings
const view = ref('controls');

const device_type = computed(
    () => props.device_types[props.device?.type] ?? { name: 'Device', icon: 'sym_r_devices', tone: 'cyan' },
);
const controls = computed(() => device_controls(props.device, props.abilities));
const toggle = computed(() => find_control(props.device, props.abilities, 'toggle'));
const sliders = computed(() => controls.value.filter((ability) => ability.control.type === 'slider'));
const color = computed(() => find_control(props.device, props.abilities, 'color'));
const color_value = computed(() => (color.value ? (props.device.state[color.value.field] ?? null) : null));
const modes = computed(() => controls.value.filter((ability) => ability.control.type === 'mode'));

// The mode whose settings are all listed, in the mode view
const browsed_field = ref(null);
const browsed_mode = computed(() => modes.value.find((mode) => mode.field === browsed_field.value) ?? null);

const browse = (mode) => {
    browsed_field.value = mode.field;
    view.value = 'mode';
};

// Abilities without a known control are shown as plain values
const readings = computed(() =>
    controls.value.filter((ability) => !['toggle', 'slider', 'color', 'mode'].includes(ability.control.type)),
);

const on = computed(() => is_on(props.device, props.abilities));
const active = computed(() => props.device.is_online && is_active(props.device, props.abilities));
const controllable = computed(() => can_control(props.device));
const room_name = computed(() => props.rooms.find((room) => room.id === props.device.room_id)?.name);

const title = computed(() => {
    if (view.value === 'color') {
        return color.value.control.label;
    }

    if (view.value === 'mode') {
        return browsed_mode.value?.control.label;
    }

    return view.value === 'settings' ? 'Device settings' : props.device.name;
});

const subtitle = computed(() => (view.value === 'controls' ? (room_name.value ?? device_type.value.name) : props.device.name));

// Slider levels while they're being dragged, shown in the headline
const preview = reactive({});

// The big text over the main control: the level, or whether it's on
const headline = computed(() => {
    const dragged = sliders.value.find((slider) => preview[slider.field] !== undefined);

    if (dragged) {
        return `${preview[dragged.field]}${dragged.control.unit ?? ''}`;
    }

    return status_text(props.device, props.abilities);
});

// Names the level under the headline, e.g. "Brightness"
const headline_label = computed(() => {
    const showing_level = sliders.value.length && props.device.is_online && on.value !== false;

    return showing_level ? sliders.value[0].control.label : '';
});

const notice = computed(() => {
    if (!props.device.is_online) {
        return {
            icon: 'sym_r_wifi_off',
            text: `${last_seen_text(props.device.board)}. It can't be controlled until its board is back online.`,
        };
    }

    // A sensor only ever reports, so there's nothing to explain
    const has_controls = toggle.value || sliders.value.length || color.value || modes.value.length;

    if (props.device.is_passive && has_controls) {
        return { icon: 'sym_r_visibility', text: 'This device only reports its state.' };
    }

    return null;
});

const set_state = (changes) => emit('set-state', changes);

const toggle_power = () => set_state({ [toggle.value.field]: !on.value });

const commit_slider = (slider, value) => {
    delete preview[slider.field];
    set_state(slider_changes(props.device, props.abilities, slider, value));
};

// Picking a colour or a mode's setting switches the device on to show it
const switched_on = () => (toggle.value && !on.value ? { [toggle.value.field]: true } : {});

const set_color = (value) => set_state({ [color.value.field]: value, ...switched_on() });

const set_mode = (mode, value) => set_state({ [mode.field]: value, ...switched_on() });

const format_reading = (ability) => {
    const value = props.device.state[ability.field];

    if (typeof value === 'boolean') {
        return value ? 'On' : 'Off';
    }

    return value === undefined ? '—' : `${value}${ability.control.unit ?? ''}`;
};

// Settings
const room_options = computed(() => [
    { label: 'Not in a room', value: null },
    ...props.rooms.map((room) => ({ label: room.name, value: room.id })),
]);

const form = useForm({
    name: '',
    room_id: null,
});

// Reset on opening, and when a device of the same board is opened from here
watch([() => props.modelValue, () => props.device?.uuid], ([open], [was_open]) => {
    if (!open || !props.device) {
        return;
    }

    if (!was_open) {
        view.value = 'controls';
    }

    form.name = props.device.name;
    form.room_id = props.device.room_id;
    form.clearErrors();
});

const save_settings = () => {
    form.patch(route('devices.update', props.device.uuid), {
        preserveScroll: true,
        preserveState: true,
        only: ['devices'],
        onSuccess: () => {
            view.value = 'controls';
            $q.notify({ type: 'positive', message: 'Device saved.' });
        },
    });
};

// Board
const board_status = computed(() => {
    const last_active = props.device.board.last_active;

    if (!props.device.is_online) {
        return `Offline · ${last_seen_text(props.device.board)}`;
    }

    return last_active ? `Online · last check-in ${time_ago(last_active)}` : 'Online';
});

const board_facts = computed(() => [
    { label: 'Model', value: props.device.board.model },
    { label: 'Hardware', value: props.device.board.hw_version },
    { label: 'Firmware', value: props.device.board.sw_version },
]);

const copy_mac_address = () => {
    copyToClipboard(props.device.board.mac_address).then(() =>
        $q.notify({ message: 'MAC address copied.', icon: 'sym_r_content_copy' }),
    );
};

const close = () => emit('update:modelValue', false);
</script>

<template>
    <q-dialog
        :model-value="modelValue && !!device"
        :position="$q.screen.lt.sm ? 'bottom' : 'right'"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <q-card
            v-if="device"
            class="device-panel column no-wrap"
            :class="[`tone-${device_type.tone ?? 'cyan'}`, { 'device-panel--active': active }]"
            :style="tone_style(device, abilities)"
        >
            <div v-if="$q.screen.lt.sm" class="device-panel__handle" />

            <header class="device-panel__header">
                <q-btn
                    v-if="view !== 'controls'"
                    flat
                    round
                    icon="sym_r_arrow_back"
                    aria-label="Back to controls"
                    @click="view = 'controls'"
                />
                <span v-else class="device-panel__icon">
                    <q-icon :name="device_type.icon" size="24px" />
                </span>

                <div class="col" style="min-width: 0">
                    <div class="md-title ellipsis">{{ title }}</div>
                    <div class="device-panel__subtitle ellipsis">{{ subtitle }}</div>
                </div>

                <q-btn
                    v-if="can_manage && view === 'controls'"
                    flat
                    round
                    icon="sym_r_settings"
                    aria-label="Device settings"
                    @click="view = 'settings'"
                />
                <q-btn flat round icon="sym_r_close" aria-label="Close" @click="close" />
            </header>

            <!-- Controls -->
            <div v-if="view === 'controls'" class="device-panel__body device-panel__body--controls">
                <div v-if="notice" class="device-panel__notice">
                    <q-icon :name="notice.icon" size="20px" />
                    <span>{{ notice.text }}</span>
                </div>

                <!-- Power, the level or state, and the colour in one row -->
                <div v-if="toggle || sliders.length || color" class="device-panel__hero">
                    <div class="device-panel__hero-side">
                        <button
                            v-if="toggle && sliders.length"
                            type="button"
                            class="round-action"
                            :class="{ 'round-action--on': active }"
                            :disabled="!controllable"
                            :aria-label="on ? 'Turn off' : 'Turn on'"
                            :aria-pressed="on"
                            @click="toggle_power"
                        >
                            <q-icon name="sym_r_power_settings_new" size="28px" />
                            <q-tooltip>{{ on ? 'Turn off' : 'Turn on' }}</q-tooltip>
                        </button>
                    </div>

                    <div class="col text-center" style="min-width: 0">
                        <div class="device-panel__headline ellipsis">{{ headline }}</div>
                        <div v-if="headline_label" class="md-title-small text-muted">{{ headline_label }}</div>
                    </div>

                    <div class="device-panel__hero-side">
                        <button
                            v-if="color"
                            type="button"
                            class="round-action round-action--color"
                            :disabled="!controllable"
                            :aria-label="color.control.label"
                            @click="view = 'color'"
                        >
                            <span
                                class="round-action__swatch"
                                :style="color_value === null ? null : { background: int_to_hex(color_value) }"
                            />
                            <q-tooltip>{{ color.control.label }}</q-tooltip>
                        </button>
                    </div>
                </div>

                <!-- The level, or the power of a device without one. Shorter when modes follow. -->
                <div v-if="sliders.length" class="row justify-center" style="gap: 20px">
                    <div v-for="slider in sliders" :key="slider.field" class="column items-center" style="gap: 8px">
                        <PillSlider
                            :model-value="Number(device.state[slider.field] ?? slider.min ?? 0)"
                            :min="slider.min ?? 0"
                            :max="slider.max ?? 100"
                            :active="active"
                            :disabled="!controllable"
                            :compact="modes.length > 0"
                            :icon="sliders.length === 1 ? device_type.icon : ''"
                            :label="slider.control.label"
                            @update:model-value="(value) => (preview[slider.field] = value)"
                            @change="(value) => commit_slider(slider, value)"
                        />
                        <div v-if="sliders.length > 1" class="md-title-small text-muted">{{ slider.control.label }}</div>
                    </div>
                </div>

                <button
                    v-else-if="toggle"
                    type="button"
                    class="power-pill"
                    :class="{ 'power-pill--on': active, 'power-pill--compact': modes.length > 0 }"
                    :disabled="!controllable"
                    :aria-label="on ? 'Turn off' : 'Turn on'"
                    :aria-pressed="on"
                    @click="toggle_power"
                >
                    <q-icon name="sym_r_power_settings_new" size="36px" />
                </button>

                <!-- Used the most, so straight under the main control -->
                <div v-if="modes.length" class="device-panel__modes">
                    <ModePicker
                        v-for="mode in modes"
                        :key="mode.field"
                        :options="mode_options(device, mode)"
                        :value="device.state[mode.field] ?? null"
                        :label="mode.control.label"
                        :icon="mode.control.icon ?? ''"
                        :disabled="!controllable"
                        @change="(value) => set_mode(mode, value)"
                        @browse="browse(mode)"
                    />
                </div>

                <div v-if="readings.length" class="device-panel__readings">
                    <div v-for="reading in readings" :key="reading.field" class="device-panel__reading">
                        <q-icon :name="reading.control.icon ?? 'sym_r_sensors'" size="24px" class="device-panel__reading-icon" />
                        <div class="device-panel__reading-value">{{ format_reading(reading) }}</div>
                        <div class="text-body2 text-muted">{{ reading.control.label ?? reading.field }}</div>
                    </div>
                </div>
            </div>

            <!-- Colour -->
            <div v-else-if="view === 'color'" class="device-panel__body device-panel__body--controls">
                <ColorPicker :value="color_value" :disabled="!controllable" @change="set_color" />
            </div>

            <!-- Every setting of one mode, e.g. all the effects -->
            <div v-else-if="view === 'mode' && browsed_mode" class="device-panel__body">
                <ModeList
                    :options="mode_options(device, browsed_mode)"
                    :value="device.state[browsed_mode.field] ?? null"
                    :label="browsed_mode.control.label"
                    :disabled="!controllable"
                    @change="(value) => set_mode(browsed_mode, value)"
                />
            </div>

            <!-- Settings -->
            <div v-else-if="view === 'settings'" class="device-panel__body">
                <q-form class="column" style="gap: 8px" @submit="save_settings">
                    <q-input
                        v-model="form.name"
                        outlined
                        label="Name"
                        :error="!!form.errors.name"
                        :error-message="form.errors.name"
                    >
                        <template #prepend><q-icon :name="device_type.icon" /></template>
                    </q-input>

                    <q-select
                        v-model="form.room_id"
                        outlined
                        label="Room"
                        :options="room_options"
                        emit-value
                        map-options
                        :error="!!form.errors.room_id"
                        :error-message="form.errors.room_id"
                    >
                        <template #prepend><q-icon name="sym_r_meeting_room" /></template>
                    </q-select>

                    <q-btn
                        type="submit"
                        color="primary"
                        unelevated
                        rounded
                        no-caps
                        size="lg"
                        label="Save"
                        class="full-width q-mt-sm"
                        :loading="form.processing"
                    />
                </q-form>

                <!-- The board that drives the device -->
                <section class="board-card q-mt-xl" aria-label="Board">
                    <div class="row items-center no-wrap" style="gap: 14px">
                        <span class="board-card__icon"><q-icon name="sym_r_developer_board" size="24px" /></span>
                        <div class="col" style="min-width: 0">
                            <div class="md-label text-muted">Board</div>
                            <div class="md-title-small ellipsis">{{ device.board.name }}</div>
                        </div>
                    </div>

                    <div class="board-card__status" :class="{ 'board-card__status--online': device.is_online }">
                        <span class="board-card__dot" />
                        {{ board_status }}
                    </div>

                    <BoardCommands :board="device.board" :disabled="!device.is_online" />

                    <div class="board-card__facts">
                        <div v-for="fact in board_facts" :key="fact.label" class="board-card__fact">
                            <div class="md-label text-muted">{{ fact.label }}</div>
                            <div class="text-weight-medium ellipsis">{{ fact.value }}</div>
                        </div>
                    </div>

                    <div class="board-card__mac">
                        <div class="col" style="min-width: 0">
                            <div class="md-label text-muted">MAC address</div>
                            <div class="board-card__mono ellipsis">{{ device.board.mac_address }}</div>
                        </div>
                        <q-btn flat round icon="sym_r_content_copy" aria-label="Copy MAC address" @click="copy_mac_address" />
                    </div>

                    <div v-if="board_devices.length" class="q-mt-md">
                        <div class="md-label text-muted q-mb-sm">Also on this board</div>
                        <div class="row" style="gap: 8px">
                            <button
                                v-for="other_device in board_devices"
                                :key="other_device.uuid"
                                type="button"
                                class="md-chip"
                                @click="emit('open-device', other_device.uuid)"
                            >
                                <q-icon :name="device_types[other_device.type]?.icon ?? 'sym_r_devices'" size="18px" />
                                {{ other_device.name }}
                            </button>
                        </div>
                    </div>
                </section>
            </div>
        </q-card>
    </q-dialog>
</template>

<style scoped>
/* A side sheet floating at the right edge; a bottom sheet on phones */
.device-panel {
    width: 440px;
    max-width: 100vw;
    height: calc(100vh - 32px);
    max-height: calc(100vh - 32px) !important;
    margin: 16px;
    border-radius: 28px !important;
    background: var(--md-surface) !important;
    box-shadow: 0 12px 48px rgb(0 0 0 / 0.18);
}

:global(.body--dark) .device-panel {
    background: var(--md-surface-container) !important;
}

@media (max-width: 599.98px) {
    .device-panel {
        width: 100%;
        height: auto;
        max-height: 92vh !important;
        margin: 0;
        border-radius: 28px 28px 0 0 !important;
    }
}

.device-panel__handle {
    flex: none;
    width: 32px;
    height: 4px;
    margin: 12px auto 0;
    border-radius: 2px;
    background: color-mix(in srgb, var(--md-on-surface-variant) 40%, transparent);
}

.device-panel__header {
    display: flex;
    align-items: center;
    gap: 12px;
    flex: none;
    padding: 16px 12px 8px 20px;
}

.device-panel__icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: var(--md-surface-container-highest);
    color: var(--md-on-surface-variant);
    transition:
        background-color 0.25s ease,
        color 0.25s ease;
}

.device-panel--active .device-panel__icon {
    background: var(--tone-solid);
    color: var(--tone-on-solid);
}

.device-panel__subtitle {
    font-size: 14px;
    color: var(--md-on-surface-variant);
}

.device-panel__body {
    flex: 1;
    overflow-y: auto;
    padding: 16px 24px 32px;
}

.device-panel__body--controls {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 24px;
}

.device-panel__hero {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
}

/* Kept even when empty, so the headline stays in the middle */
.device-panel__hero-side {
    flex: none;
    width: 64px;
}

.device-panel__modes {
    display: flex;
    flex-direction: column;
    gap: 12px;
    width: 100%;
}

.device-panel__notice {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    padding: 12px 16px;
    border-radius: 16px;
    background: var(--md-surface-container-high);
    color: var(--md-on-surface-variant);
    font-size: 14px;
}

.device-panel__headline {
    font-size: 56px;
    font-weight: 400;
    line-height: 1.1;
    letter-spacing: -0.02em;
}

/* The power of a device without a level: as big as a level would be */
.power-pill {
    display: flex;
    align-items: flex-end;
    justify-content: center;
    width: 128px;
    height: min(44vh, 340px);
    min-height: 220px;
    padding-bottom: 28px;
    border: 0;
    border-radius: 40px;
    background: var(--md-surface-container-highest);
    color: var(--md-on-surface-variant);
    cursor: pointer;
    transition:
        background 0.3s ease,
        color 0.3s ease,
        box-shadow 0.3s ease;
}

.power-pill--compact {
    height: min(30vh, 240px);
    min-height: 180px;
}

.power-pill--on {
    background: linear-gradient(to top, var(--tone-solid), color-mix(in srgb, var(--tone-solid) 62%, #ffffff));
    color: var(--tone-on-solid);
    box-shadow: 0 24px 60px -24px var(--tone-solid);
}

.power-pill:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 4px;
}

.power-pill:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

.round-action {
    display: grid;
    place-items: center;
    width: 64px;
    height: 64px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: var(--md-surface-container-highest);
    color: var(--md-on-surface-variant);
    cursor: pointer;
    transition:
        background-color 0.25s ease,
        color 0.25s ease,
        transform 0.15s ease;
}

.round-action:hover:not(:disabled) {
    transform: scale(1.06);
}

.round-action:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 3px;
}

.round-action:disabled {
    cursor: not-allowed;
    opacity: 0.4;
}

.round-action--on {
    background: var(--tone-solid);
    color: var(--tone-on-solid);
}

/* A ring of the whole wheel round the light's colour */
.round-action--color {
    background: conic-gradient(#ff0000, #ffff00, #00ff00, #00ffff, #0000ff, #ff00ff, #ff0000);
}

.round-action__swatch {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    border: 4px solid var(--md-surface);
    background: var(--md-surface-container-highest);
}

:global(.body--dark) .round-action__swatch {
    border-color: var(--md-surface-container);
}

.device-panel__readings {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 12px;
    width: 100%;
}

.device-panel__reading {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 20px;
    border-radius: 24px;
    background: var(--tone-container);
    color: var(--tone-on-container);
}

.device-panel__reading-icon {
    color: var(--tone-solid);
    margin-bottom: 8px;
}

.device-panel__reading-value {
    font-size: 36px;
    line-height: 1.1;
}

.board-card {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 20px;
    border-radius: 24px;
    background: var(--md-surface-container-low);
}

:global(.body--dark) .board-card {
    background: var(--md-surface-container-high);
}

.board-card__icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: var(--md-secondary-container);
    color: var(--md-on-secondary-container);
}

.board-card__status {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    color: var(--md-on-surface-variant);
}

.board-card__dot {
    flex: none;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: var(--md-outline);
}

.board-card__status--online .board-card__dot {
    background: #22c55e;
    box-shadow: 0 0 0 4px color-mix(in srgb, #22c55e 25%, transparent);
}

.board-card__facts {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}

/* Model names like "WEMOS D1 mini" get the full width */
.board-card__fact:first-child {
    grid-column: 1 / -1;
}

.board-card__fact,
.board-card__mac {
    padding: 12px 14px;
    border-radius: 16px;
    background: var(--md-surface);
}

:global(.body--dark) .board-card__fact,
:global(.body--dark) .board-card__mac {
    background: var(--md-surface-container-highest);
}

.board-card__fact > div + div {
    margin-top: 2px;
}

.board-card__mac {
    display: flex;
    align-items: center;
    gap: 8px;
    padding-right: 6px;
}

.board-card__mono {
    margin-top: 2px;
    font-family: ui-monospace, 'Cascadia Mono', 'SF Mono', Menlo, monospace;
    font-weight: 500;
    letter-spacing: 0.02em;
}
</style>
