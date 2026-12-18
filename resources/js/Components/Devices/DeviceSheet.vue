<script setup>
// A device's controls, built from its abilities, its history, and its settings
// (name, room and colour) for the people who manage the home. A side sheet on bigger screens and
// a bottom sheet on phones. Its one main control — the level, or the power for
// a device without one — is the big thing in the middle.
import { computed, reactive, ref, watch } from 'vue';
import { copyToClipboard, useQuasar } from 'quasar';
import { useStore } from 'vuex';
import BoardCommands from '@/Components/Boards/BoardCommands.vue';
import ColorPicker from '@/Components/Devices/ColorPicker.vue';
import DeviceHistory from '@/Components/Devices/DeviceHistory.vue';
import ModeList from '@/Components/Devices/ModeList.vue';
import ModePicker from '@/Components/Devices/ModePicker.vue';
import PillSlider from '@/Components/Devices/PillSlider.vue';
import ReadingChart from '@/Components/Devices/ReadingChart.vue';
import {
    can_control,
    device_controls,
    find_control,
    int_to_hex,
    is_active,
    is_on,
    last_seen_text,
    mode_options,
    shown_modes,
    slider_changes,
    status_text,
    tone_of,
    tone_style,
} from '@/composables/use_devices';
import { use_back_button } from '@/composables/use_back_button';
import { form_errors } from '@/composables/use_errors';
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
});

const emit = defineEmits(['update:modelValue', 'open-device']);

const $q = useQuasar();
const store = useStore();

const abilities = computed(() => store.state.catalog.abilities);
const type_of = (device) => store.getters['catalog/type_of'](device);
const rooms = computed(() => store.getters['homes/rooms_of'](props.device?.home_uuid));

// The people who own the home rename the device and move it between rooms
const can_manage = computed(() => store.getters['homes/find'](props.device?.home_uuid)?.can_manage ?? false);

// The other devices driven by the same board
const board_devices = computed(() =>
    props.device
        ? store.getters['devices/on_board'](props.device.board.uuid).filter((device) => device.uuid !== props.device.uuid)
        : [],
);

// controls, color (the big colour picker), mode (every setting of one mode), history or settings
const view = ref('controls');

const device_type = computed(() => type_of(props.device));
const controls = computed(() => device_controls(props.device, abilities.value));
const toggle = computed(() => find_control(props.device, abilities.value, 'toggle'));
const sliders = computed(() => controls.value.filter((ability) => ability.control.type === 'slider'));
const color = computed(() => find_control(props.device, abilities.value, 'color'));
const color_value = computed(() => (color.value ? (props.device.state[color.value.field] ?? null) : null));
// An effect's speed only while it runs one, right under it
const modes = computed(() => shown_modes(props.device, controls.value.filter((ability) => ability.control.type === 'mode')));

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

// Readings aren't in the history, so a sensor has none to show
const has_history = computed(() => readings.value.length < controls.value.length);

// The reading whose chart is shown, picked by its tile; the first one until then
const charted_field = ref(null);
const chartable = computed(() => readings.value.filter((reading) => reading.control.type === 'reading'));
const charted = computed(
    () => chartable.value.find((reading) => reading.field === charted_field.value) ?? chartable.value[0] ?? null,
);
const is_charted = (reading) => chartable.value.length > 1 && reading.field === charted.value?.field;

const on = computed(() => is_on(props.device, abilities.value));
const active = computed(() => props.device.is_online && is_active(props.device, abilities.value));
const controllable = computed(() => can_control(props.device));
const room_name = computed(() => rooms.value.find((room) => room.uuid === props.device.room_uuid)?.name);

const title = computed(() => {
    if (view.value === 'color') {
        return color.value.control.label;
    }

    if (view.value === 'mode') {
        return browsed_mode.value?.control.label;
    }

    if (view.value === 'history') {
        return 'History';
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

    return status_text(props.device, abilities.value);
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

const set_state = (changes) => store.dispatch('devices/set_state', { uuid: props.device.uuid, changes });

const toggle_power = () => set_state({ [toggle.value.field]: !on.value });

const commit_slider = (slider, value) => {
    delete preview[slider.field];
    set_state(slider_changes(props.device, abilities.value, slider, value));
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

// Settings. A room or a colour takes effect as soon as it's picked, the name
// once it's typed.
const room_options = computed(() => [
    { label: 'Not in a room', value: null },
    ...rooms.value.map((room) => ({ label: room.name, value: room.uuid })),
]);

const tones = computed(() => store.state.catalog.tones);

const form = reactive({
    name: '',
    room_uuid: null,
    tone: null,
});

// What the server refused, by field
const errors = ref({});

// Reset on opening, and when a device of the same board is opened from here
watch([() => props.modelValue, () => props.device?.uuid], ([open], [was_open]) => {
    if (!open || !props.device) {
        return;
    }

    if (!was_open) {
        view.value = 'controls';
        charted_field.value = null;
    }

    form.name = props.device.name;
    form.room_uuid = props.device.room_uuid;
    form.tone = props.device.tone;
    errors.value = {};
});

// The panel shows a picked colour straight away, before the server has it
const tone = computed(() => tone_of(view.value === 'settings' ? form : props.device, device_type.value));

// Each change is sent on its own and resolves to whether it was saved. A
// picked room or colour the server refuses goes back to the device's own; a
// typed name stays to be corrected.
const save = async (fields) => {
    const changes = Object.fromEntries(fields.map((field) => [field, form[field]]));

    try {
        await store.dispatch('devices/update', { uuid: props.device.uuid, changes });
        errors.value = {};

        return true;
    } catch (error) {
        errors.value = form_errors(error);
        fields.filter((field) => field !== 'name').forEach((field) => (form[field] = props.device[field]));

        return false;
    }
};

const name_changed = computed(() => form.name.trim() !== props.device.name);

const save_name = async () => {
    // Typed back to the saved name, there is nothing wrong with it
    if (!name_changed.value) {
        errors.value = { ...errors.value, name: undefined };
        return;
    }

    if (await save(['name'])) {
        $q.notify({ message: 'Name saved.', icon: 'sym_r_check' });
    }
};

const pick_room = (room_uuid) => {
    form.room_uuid = room_uuid;
    save(['room_uuid']);
};

const pick_tone = (picked) => {
    form.tone = picked;
    save(['tone']);
};

const tone_name = (name) => name.charAt(0).toUpperCase() + name.slice(1);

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

// Back goes from the colour, a mode, the history or the settings to the controls, and from
// the controls closes the panel
const open = computed(() => props.modelValue && Boolean(props.device));

use_back_button(
    () => (open.value ? (view.value === 'controls' ? 1 : 2) : 0),
    () => (view.value === 'controls' ? close() : (view.value = 'controls')),
);
</script>

<template>
    <q-dialog
        :model-value="open"
        :position="$q.screen.lt.sm ? 'bottom' : 'right'"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <q-card
            v-if="device"
            class="device-panel column no-wrap"
            :class="[`tone-${tone}`, { 'device-panel--active': active }]"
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
                    v-if="has_history && view === 'controls'"
                    flat
                    round
                    icon="sym_r_history"
                    aria-label="History"
                    @click="view = 'history'"
                >
                    <q-tooltip>History</q-tooltip>
                </q-btn>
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
                            :icon="slider.control.icon ?? (sliders.length === 1 ? device_type.icon : '')"
                            :unit="slider.control.unit ?? ''"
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

                <!-- With several readings, each tile picks the chart under them -->
                <div v-if="readings.length" class="device-panel__readings">
                    <component
                        :is="chartable.length > 1 ? 'button' : 'div'"
                        v-for="reading in readings"
                        :key="reading.field"
                        :type="chartable.length > 1 ? 'button' : undefined"
                        class="device-panel__reading"
                        :class="{ 'device-panel__reading--picked': is_charted(reading) }"
                        :aria-pressed="chartable.length > 1 ? is_charted(reading) : undefined"
                        @click="charted_field = reading.field"
                    >
                        <q-icon :name="reading.control.icon ?? 'sym_r_sensors'" size="24px" class="device-panel__reading-icon" />
                        <div class="device-panel__reading-value">{{ format_reading(reading) }}</div>
                        <div class="text-body2 text-muted">{{ reading.control.label ?? reading.field }}</div>
                    </component>
                </div>

                <ReadingChart v-if="charted" :key="`${device.uuid}/${charted.field}`" :device="device" :reading="charted" />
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

            <!-- What changed, when and who changed it -->
            <div v-else-if="view === 'history'" class="device-panel__body">
                <DeviceHistory :key="device.uuid" :device="device" />
            </div>

            <!-- Settings -->
            <div v-else-if="view === 'settings'" class="device-panel__body settings">
                <section class="settings__section">
                    <h3 class="settings__title">Name</h3>
                    <q-input
                        v-model="form.name"
                        filled
                        maxlength="255"
                        aria-label="Name"
                        hide-bottom-space
                        class="settings__name"
                        :error="!!errors.name"
                        :error-message="errors.name"
                        @blur="save_name"
                        @keyup.enter="save_name"
                    >
                        <template #append>
                            <q-btn
                                v-if="name_changed"
                                flat
                                round
                                dense
                                icon="sym_r_check"
                                aria-label="Save the name"
                                @click="save_name"
                            />
                        </template>
                    </q-input>
                </section>

                <!-- A light that has a colour is shown in it instead -->
                <section v-if="!color" class="settings__section">
                    <h3 class="settings__title">Colour</h3>
                    <div class="tone-swatches" role="radiogroup" aria-label="Colour">
                        <button
                            v-for="name in tones"
                            :key="name"
                            type="button"
                            role="radio"
                            class="tone-swatch"
                            :class="[`tone-${name}`, { 'tone-swatch--picked': name === tone }]"
                            :aria-checked="name === tone"
                            :aria-label="tone_name(name)"
                            @click="pick_tone(name)"
                        >
                            <q-icon v-if="name === tone" name="sym_r_check" size="20px" />
                        </button>
                    </div>
                    <div v-if="errors.tone" class="settings__error">{{ errors.tone }}</div>
                </section>

                <section class="settings__section">
                    <h3 class="settings__title">Room</h3>
                    <div class="settings__list" role="radiogroup" aria-label="Room">
                        <button
                            v-for="option in room_options"
                            :key="option.value ?? 'none'"
                            type="button"
                            role="radio"
                            class="settings__row"
                            :class="{ 'settings__row--picked': option.value === form.room_uuid }"
                            :aria-checked="option.value === form.room_uuid"
                            @click="pick_room(option.value)"
                        >
                            <q-icon :name="option.value === null ? 'sym_r_block' : 'sym_r_meeting_room'" size="22px" />
                            <span class="col ellipsis">{{ option.label }}</span>
                            <q-icon v-if="option.value === form.room_uuid" name="sym_r_check" size="22px" class="settings__check" />
                        </button>
                    </div>
                    <div v-if="errors.room_uuid" class="settings__error">{{ errors.room_uuid }}</div>
                </section>

                <!-- The board that drives the device -->
                <section class="settings__section">
                    <h3 class="settings__title">Board</h3>
                    <div class="board-box">
                        <div class="board-box__head">
                            <span class="board-box__icon"><q-icon name="sym_r_developer_board" size="24px" /></span>
                            <div class="col" style="min-width: 0">
                                <div class="text-weight-medium ellipsis">{{ device.board.name }}</div>
                                <div class="board-box__status" :class="{ 'board-box__status--online': device.is_online }">
                                    <span class="board-box__dot" />
                                    <span class="ellipsis">{{ board_status }}</span>
                                </div>
                            </div>
                        </div>

                        <BoardCommands :board="device.board" :disabled="!device.is_online" />

                        <dl class="board-box__facts">
                            <div v-for="fact in board_facts" :key="fact.label" class="board-box__fact">
                                <dt>{{ fact.label }}</dt>
                                <dd class="ellipsis">{{ fact.value }}</dd>
                            </div>
                            <div class="board-box__fact">
                                <dt>MAC address</dt>
                                <dd class="board-box__mono ellipsis">{{ device.board.mac_address }}</dd>
                                <q-btn
                                    flat
                                    round
                                    dense
                                    size="sm"
                                    icon="sym_r_content_copy"
                                    aria-label="Copy MAC address"
                                    @click="copy_mac_address"
                                />
                            </div>
                        </dl>
                    </div>
                </section>

                <section v-if="board_devices.length" class="settings__section">
                    <h3 class="settings__title">Also on this board</h3>
                    <div class="settings__list">
                        <button
                            v-for="other_device in board_devices"
                            :key="other_device.uuid"
                            type="button"
                            class="settings__row"
                            @click="emit('open-device', other_device.uuid)"
                        >
                            <span class="settings__row-icon" :class="`tone-${tone_of(other_device, type_of(other_device))}`">
                                <q-icon :name="type_of(other_device).icon" size="20px" />
                            </span>
                            <span class="col ellipsis">{{ other_device.name }}</span>
                            <q-icon name="sym_r_chevron_right" size="22px" class="settings__check" />
                        </button>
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

.body--dark .device-panel {
    background: var(--md-surface-container) !important;
}

/* A fixed height, so a search that leaves few results doesn't sink the sheet
   and its search box under the keyboard */
@media (max-width: 599.98px) {
    .device-panel {
        width: 100%;
        height: 92vh;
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

.body--dark .round-action__swatch {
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
    border: 0;
    border-radius: 24px;
    background: var(--tone-container);
    color: var(--tone-on-container);
    font: inherit;
    text-align: left;
    transition:
        background-color 0.2s ease,
        color 0.2s ease;
}

/* With several readings, a tile picks the chart */
button.device-panel__reading {
    cursor: pointer;
}

/* Several readings: the one in the chart keeps its colour, the others step back */
.device-panel__readings:has(.device-panel__reading--picked) .device-panel__reading:not(.device-panel__reading--picked) {
    background: var(--md-surface-container-high);
    color: var(--md-on-surface);
}

.device-panel__reading-icon {
    color: var(--tone-solid);
    margin-bottom: 8px;
}

.device-panel__reading-value {
    font-size: 36px;
    line-height: 1.1;
}

/* Settings: labelled sections, picked rows tinted like the controls */
.settings {
    display: flex;
    flex-direction: column;
    gap: 28px;
}

.settings__title {
    margin: 0 0 10px 4px;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.4;
    color: var(--md-on-surface-variant);
}

.settings__name :deep(.q-field__control) {
    height: 56px;
    border-radius: 16px;
}

.settings__name :deep(.q-field__control::before),
.settings__name :deep(.q-field__control::after) {
    display: none;
}

.settings__name :deep(.q-field__native) {
    font-size: 16px;
    font-weight: 500;
}

.settings__list {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 6px;
    border-radius: 24px;
    background: var(--md-surface-container-low);
}

.body--dark .settings__list {
    background: var(--md-surface-container-high);
}

.settings__row {
    display: flex;
    align-items: center;
    gap: 14px;
    min-height: 52px;
    padding: 0 14px;
    border: 0;
    border-radius: 18px;
    background: transparent;
    color: var(--md-on-surface);
    font: inherit;
    font-size: 15px;
    text-align: left;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.settings__row:hover {
    background: color-mix(in srgb, var(--md-on-surface) 6%, transparent);
}

.settings__row:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.settings__row > .q-icon:first-child {
    color: var(--md-on-surface-variant);
}

.settings__row--picked,
.settings__row--picked:hover {
    background: var(--tone-container);
    color: var(--tone-on-container);
    font-weight: 500;
}

.settings__row--picked > .q-icon:first-child,
.settings__row--picked .settings__check {
    color: var(--tone-solid);
}

.settings__check {
    color: var(--md-on-surface-variant);
}

.settings__row-icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 36px;
    height: 36px;
    margin-left: -4px;
    border-radius: 50%;
    background: var(--tone-container);
    color: var(--tone-on-container);
}

.settings__error {
    margin: 8px 0 0 4px;
    font-size: 13px;
    color: var(--q-negative);
}

/* Colours: soft pastels, the picked one ringed */
.tone-swatches {
    display: grid;
    grid-template-columns: repeat(8, minmax(0, 1fr));
    gap: 10px;
}

.tone-swatch {
    display: grid;
    place-items: center;
    aspect-ratio: 1;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: var(--tone-container);
    color: var(--tone-on-container);
    cursor: pointer;
    transition:
        transform 0.15s ease,
        box-shadow 0.15s ease;
}

.body--dark .tone-swatch {
    background: var(--tone-solid);
    color: var(--tone-on-solid);
}

.tone-swatch:hover {
    transform: scale(1.08);
}

.tone-swatch:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 3px;
}

.tone-swatch--picked {
    box-shadow:
        0 0 0 3px var(--md-surface),
        0 0 0 5px var(--tone-solid);
}

.body--dark .tone-swatch--picked {
    box-shadow:
        0 0 0 3px var(--md-surface-container),
        0 0 0 5px var(--tone-solid);
}

/* The board: who it is, its commands and what it's made of */
.board-box {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 16px;
    border-radius: 24px;
    background: var(--md-surface-container-low);
}

.body--dark .board-box {
    background: var(--md-surface-container-high);
}

.board-box__head {
    display: flex;
    align-items: center;
    gap: 14px;
}

.board-box__icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 44px;
    height: 44px;
    border-radius: 14px;
    background: var(--md-secondary-container);
    color: var(--md-on-secondary-container);
}

.board-box__status {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 2px;
    font-size: 13px;
    color: var(--md-on-surface-variant);
}

.board-box__dot {
    flex: none;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--md-outline);
}

.board-box__status--online .board-box__dot {
    background: #22c55e;
    box-shadow: 0 0 0 3px color-mix(in srgb, #22c55e 25%, transparent);
}

.board-box__facts {
    margin: 0;
    padding: 4px 16px;
    border-radius: 18px;
    background: var(--md-surface);
}

.body--dark .board-box__facts {
    background: var(--md-surface-container-highest);
}

.board-box__fact {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 44px;
    font-size: 14px;
}

.board-box__fact + .board-box__fact {
    border-top: 1px solid var(--md-outline-variant);
}

.board-box__fact dt {
    flex: none;
    color: var(--md-on-surface-variant);
}

.board-box__fact dd {
    flex: 1;
    min-width: 0;
    margin: 0;
    font-weight: 500;
    text-align: right;
}

.board-box__fact .q-btn {
    margin-right: -8px;
}

/* Small enough to fit whole on a phone */
.board-box__mono {
    font-family: ui-monospace, 'Cascadia Mono', 'SF Mono', Menlo, monospace;
    font-size: 13px;
}
</style>
