<script setup>
// All of a device's controls, built from its abilities, plus its settings
// (name and room) for the people who manage the home. Full screen on phones.
import { computed, reactive, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { copyToClipboard, useQuasar } from 'quasar';
import ColorSwatches from '@/Components/Devices/ColorSwatches.vue';
import ModePicker from '@/Components/Devices/ModePicker.vue';
import PillSlider from '@/Components/Devices/PillSlider.vue';
import {
    can_control,
    device_controls,
    find_control,
    is_active,
    is_on,
    mode_options,
    slider_changes,
    status_text,
    tone_style,
} from '@/composables/use_devices';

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

const view = ref('controls');

const device_type = computed(
    () => props.device_types[props.device?.type] ?? { name: 'Device', icon: 'sym_r_devices', tone: 'cyan' },
);
const controls = computed(() => device_controls(props.device, props.abilities));
const toggle = computed(() => find_control(props.device, props.abilities, 'toggle'));
const sliders = computed(() => controls.value.filter((ability) => ability.control.type === 'slider'));
const color = computed(() => find_control(props.device, props.abilities, 'color'));
const modes = computed(() => controls.value.filter((ability) => ability.control.type === 'mode'));

// Abilities without a known control are shown as plain values
const readings = computed(() =>
    controls.value.filter((ability) => !['toggle', 'slider', 'color', 'mode'].includes(ability.control.type)),
);

const on = computed(() => is_on(props.device, props.abilities));
const active = computed(() => props.device.is_online && is_active(props.device, props.abilities));
const controllable = computed(() => can_control(props.device));
const room_name = computed(() => props.rooms.find((room) => room.id === props.device.room_id)?.name);

// Slider levels while they're being dragged, shown in the headline
const preview = reactive({});

const headline = computed(() => {
    const dragged = sliders.value.find((slider) => preview[slider.field] !== undefined);

    if (dragged) {
        return `${preview[dragged.field]}${dragged.control.unit ?? ''}`;
    }

    return status_text(props.device, props.abilities) || device_type.value.name;
});

const headline_label = computed(() => {
    if (!props.device.is_online || on.value === false) {
        return device_type.value.name;
    }

    return sliders.value[0]?.control.label ?? (on.value ? 'On' : device_type.value.name);
});

const notice = computed(() => {
    if (!props.device.is_online) {
        return { icon: 'sym_r_cloud_off', text: "This device hasn't connected yet, so it can't be controlled." };
    }

    if (props.device.is_passive) {
        return { icon: 'sym_r_visibility', text: 'This device only reports its state.' };
    }

    return null;
});

const set_state = (changes) => emit('set-state', changes);

const commit_slider = (slider, value) => {
    delete preview[slider.field];
    set_state(slider_changes(props.device, props.abilities, slider, value));
};

const set_color = (value) => {
    set_state({ [color.value.field]: value, ...(toggle.value && !on.value ? { [toggle.value.field]: true } : {}) });
};

// Like a colour, picking a mode's setting switches the device on to show it
const set_mode = (mode, value) => {
    set_state({ [mode.field]: value, ...(toggle.value && !on.value ? { [toggle.value.field]: true } : {}) });
};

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
    live_status.value = null;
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
const time_ago = (iso) => {
    const seconds = Math.round((Date.parse(iso) - Date.now()) / 1000);
    const units = [
        ['year', 31536000],
        ['month', 2592000],
        ['week', 604800],
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];
    const format = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });

    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) {
            return format.format(Math.round(seconds / size), unit);
        }
    }

    return format.format(seconds, 'second');
};

const board_status = computed(() => {
    const board = props.device.board;

    if (!props.device.is_online || !board.connected_at) {
        return "Hasn't connected yet";
    }

    return `Connected · last check-in ${time_ago(board.connected_at)}`;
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

// Board commands: the server waits for the board's answer, a few seconds at most
const sending = ref(null);
const live_status = ref(null);

const send_command = async (command) => {
    sending.value = command;

    try {
        const { data } = await axios.post(route(`boards.${command}`, props.device.board.uuid));

        return data;
    } catch (error) {
        $q.notify({
            type: 'negative',
            message: error.response?.data?.message ?? `Couldn't reach ${props.device.board.name}.`,
        });

        return null;
    } finally {
        sending.value = null;
    }
};

const ping = async () => {
    const data = await send_command('ping');

    if (data) {
        $q.notify({ type: 'positive', message: data.message });
    }
};

const show_status = async () => {
    const data = await send_command('status');

    if (data) {
        live_status.value = data.status;
    }
};

const restart = () => {
    $q.dialog({
        title: `Restart ${props.device.board.name}?`,
        message: 'Its devices stop for a few seconds while it starts again.',
        cancel: { flat: true, noCaps: true, label: 'Cancel' },
        ok: { unelevated: true, noCaps: true, color: 'negative', label: 'Restart' },
    }).onOk(async () => {
        const data = await send_command('restart');

        if (data) {
            live_status.value = null;
            $q.notify({ message: data.message, icon: 'sym_r_restart_alt' });
        }
    });
};

const format_uptime = (seconds) => {
    const days = Math.floor(seconds / 86400);
    const hours = Math.floor((seconds % 86400) / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);

    if (days) {
        return `${days} d ${hours} h`;
    }

    if (hours) {
        return `${hours} h ${minutes} min`;
    }

    return minutes ? `${minutes} min` : `${seconds} s`;
};

// A chip without a temperature sensor (the ESP32) sends no temperature
const live_facts = computed(() => {
    const status = live_status.value;

    if (!status) {
        return [];
    }

    return [
        { label: 'Wi-Fi network', value: status.ssid },
        { label: 'Signal', value: `${status.rssi} dBm` },
        { label: 'Uptime', value: format_uptime(status.uptime) },
        ...(status.temperature === undefined
            ? []
            : [{ label: 'Chip temperature', value: `${Number(status.temperature).toFixed(1)} °C` }]),
    ];
});

const close = () => emit('update:modelValue', false);
</script>

<template>
    <q-dialog
        :model-value="modelValue && !!device"
        :maximized="$q.screen.lt.sm"
        transition-show="slide-up"
        transition-hide="slide-down"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <q-card
            v-if="device"
            class="device-sheet column no-wrap"
            :class="[`tone-${device_type.tone ?? 'cyan'}`, { 'device-sheet--active': active }]"
            :style="tone_style(device, abilities)"
        >
            <div class="row items-center no-wrap q-px-md q-pt-md">
                <q-btn
                    flat
                    round
                    :icon="view === 'settings' ? 'sym_r_arrow_back' : 'sym_r_close'"
                    :aria-label="view === 'settings' ? 'Back to controls' : 'Close'"
                    @click="view === 'settings' ? (view = 'controls') : close()"
                />
                <div class="col column items-center q-px-sm" style="min-width: 0">
                    <div class="md-title ellipsis full-width text-center">
                        {{ view === 'settings' ? 'Device settings' : device.name }}
                    </div>
                    <div v-if="view === 'controls'" class="device-sheet__room">
                        <q-icon :name="room_name ? 'sym_r_meeting_room' : device_type.icon" size="16px" />
                        {{ room_name ?? device_type.name }}
                    </div>
                </div>
                <q-btn
                    v-if="can_manage && view === 'controls'"
                    flat
                    round
                    icon="sym_r_settings"
                    aria-label="Device settings"
                    @click="view = 'settings'"
                />
                <div v-else style="width: 42px" />
            </div>

            <!-- Controls -->
            <div v-if="view === 'controls'" class="col column items-center no-wrap q-px-lg q-pt-lg q-pb-xl" style="gap: 28px">
                <div class="text-center">
                    <div class="device-sheet__headline">{{ headline }}</div>
                    <div class="md-title-small text-muted q-mt-xs">{{ headline_label }}</div>
                </div>

                <div v-if="notice" class="device-sheet__notice">
                    <q-icon :name="notice.icon" size="20px" />
                    <span>{{ notice.text }}</span>
                </div>

                <div v-if="sliders.length" class="row justify-center" style="gap: 24px">
                    <div v-for="slider in sliders" :key="slider.field" class="column items-center" style="gap: 8px">
                        <PillSlider
                            :model-value="Number(device.state[slider.field] ?? slider.min ?? 0)"
                            :min="slider.min ?? 0"
                            :max="slider.max ?? 100"
                            :active="active"
                            :disabled="!controllable"
                            :icon="sliders.length === 1 ? device_type.icon : ''"
                            :label="slider.control.label"
                            @update:model-value="(value) => (preview[slider.field] = value)"
                            @change="(value) => commit_slider(slider, value)"
                        />
                        <div v-if="sliders.length > 1" class="md-title-small text-muted">{{ slider.control.label }}</div>
                    </div>
                </div>

                <button
                    v-if="toggle"
                    type="button"
                    class="power-button"
                    :class="{ 'power-button--on': on, 'power-button--large': !sliders.length }"
                    :disabled="!controllable"
                    :aria-label="on ? 'Turn off' : 'Turn on'"
                    :aria-pressed="on"
                    @click="set_state({ [toggle.field]: !on })"
                >
                    <q-icon name="sym_r_power_settings_new" :size="sliders.length ? '30px' : '44px'" />
                </button>

                <div v-if="color" class="full-width" style="max-width: 380px">
                    <div class="md-title-small text-muted text-center q-mb-md">{{ color.control.label }}</div>
                    <ColorSwatches
                        :value="device.state[color.field] ?? null"
                        :disabled="!controllable"
                        @change="set_color"
                    />
                </div>

                <div v-for="mode in modes" :key="mode.field" class="full-width" style="max-width: 380px">
                    <div class="md-title-small text-muted text-center q-mb-md">{{ mode.control.label }}</div>
                    <ModePicker
                        :options="mode_options(device, mode)"
                        :value="device.state[mode.field] ?? null"
                        :label="mode.control.label"
                        :icon="mode.control.icon ?? ''"
                        :disabled="!controllable"
                        @change="(value) => set_mode(mode, value)"
                    />
                </div>

                <div v-if="readings.length" class="device-sheet__readings full-width">
                    <div v-for="reading in readings" :key="reading.field" class="row items-center justify-between">
                        <span>{{ reading.control.label ?? reading.field }}</span>
                        <span class="text-weight-bold">{{ format_reading(reading) }}</span>
                    </div>
                </div>
            </div>

            <!-- Settings -->
            <div v-else class="col q-px-lg q-pt-lg q-pb-xl">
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
                        <span class="board-card__icon"><q-icon name="sym_r_developer_board" size="26px" /></span>
                        <div class="col" style="min-width: 0">
                            <div class="md-title-small text-muted">Board</div>
                            <div class="text-subtitle1 text-weight-bold ellipsis">{{ device.board.name }}</div>
                        </div>
                    </div>

                    <div class="board-card__status" :class="{ 'board-card__status--online': device.is_online }">
                        <span class="board-card__dot" />
                        {{ board_status }}
                    </div>

                    <div class="board-card__actions">
                        <q-btn
                            outline
                            rounded
                            no-caps
                            color="primary"
                            icon="sym_r_network_ping"
                            label="Ping"
                            :loading="sending === 'ping'"
                            :disable="!device.is_online || !!sending"
                            @click="ping"
                        />
                        <q-btn
                            outline
                            rounded
                            no-caps
                            color="primary"
                            icon="sym_r_monitor_heart"
                            label="Status"
                            :loading="sending === 'status'"
                            :disable="!device.is_online || !!sending"
                            @click="show_status"
                        />
                        <q-btn
                            outline
                            rounded
                            no-caps
                            color="negative"
                            icon="sym_r_restart_alt"
                            label="Restart"
                            :loading="sending === 'restart'"
                            :disable="!device.is_online || !!sending"
                            @click="restart"
                        />
                    </div>

                    <div v-if="live_facts.length" class="board-card__facts">
                        <div v-for="fact in live_facts" :key="fact.label" class="board-card__fact">
                            <div class="md-label text-muted">{{ fact.label }}</div>
                            <div class="text-weight-bold ellipsis">{{ fact.value }}</div>
                        </div>
                    </div>

                    <div class="board-card__facts">
                        <div v-for="fact in board_facts" :key="fact.label" class="board-card__fact">
                            <div class="md-label text-muted">{{ fact.label }}</div>
                            <div class="text-weight-bold ellipsis">{{ fact.value }}</div>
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
.device-sheet {
    width: 100%;
    max-width: 460px;
    /* The device's colour glows from the top */
    background:
        radial-gradient(120% 55% at 50% -12%, color-mix(in srgb, var(--tone-solid) 14%, transparent), transparent 72%),
        var(--md-surface-container-low) !important;
    transition: background 0.4s ease;
}

.device-sheet--active {
    background:
        radial-gradient(120% 60% at 50% -12%, color-mix(in srgb, var(--tone-solid) 42%, transparent), transparent 72%),
        var(--md-surface-container-low) !important;
}

.device-sheet__room {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-top: 2px;
    font-size: 13px;
    font-weight: 600;
    color: var(--md-on-surface-variant);
}

.device-sheet__headline {
    font-size: 64px;
    font-weight: 800;
    line-height: 1;
    letter-spacing: -0.04em;
}

.device-sheet__notice {
    display: flex;
    align-items: center;
    gap: 12px;
    max-width: 380px;
    padding: 12px 16px;
    border-radius: 16px;
    background: var(--md-surface-container-highest);
    color: var(--md-on-surface-variant);
    font-size: 14px;
}

.device-sheet__readings {
    max-width: 380px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 16px 20px;
    border-radius: 20px;
    background: var(--md-surface-container);
}

.board-card {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 20px;
    border-radius: 24px;
    background: var(--md-surface-container);
}

.board-card__icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 52px;
    height: 52px;
    border-radius: 16px;
    background: var(--brand-gradient);
    color: #ffffff;
}

.board-card__status {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    font-weight: 600;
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

.board-card__actions {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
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
    background: var(--md-surface-container-lowest);
}

:global(.body--dark) .board-card__fact,
:global(.body--dark) .board-card__mac {
    background: var(--md-surface-container-high);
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
    font-weight: 600;
    letter-spacing: 0.02em;
}

/* Material 3 large FAB shape */
.power-button {
    display: grid;
    place-items: center;
    width: 72px;
    height: 72px;
    border: 0;
    border-radius: 24px;
    background: var(--md-surface-container-highest);
    color: var(--md-on-surface-variant);
    cursor: pointer;
    transition:
        background-color 0.25s ease,
        color 0.25s ease,
        box-shadow 0.25s ease,
        border-radius 0.25s cubic-bezier(0.2, 0, 0, 1);
}

.power-button--large {
    width: 112px;
    height: 112px;
    border-radius: 36px;
}

.power-button:hover:not(:disabled) {
    border-radius: 50%;
}

.power-button:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 3px;
}

.power-button:disabled {
    cursor: not-allowed;
    opacity: 0.4;
}

.power-button--on {
    background: var(--tone-solid);
    color: var(--tone-on-solid);
    box-shadow: 0 14px 34px -12px var(--tone-solid);
}
</style>
