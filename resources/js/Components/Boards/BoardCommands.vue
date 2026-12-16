<script setup>
// Ping, Status and Restart for a board. The server waits for the board's
// answer, a few seconds at most, and a status shows what the board reported.
import { computed, ref, watch } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';

const props = defineProps({
    // At least { uuid, name }
    board: {
        type: Object,
        required: true,
    },
    // While the board can't take commands, e.g. when it's offline
    disabled: {
        type: Boolean,
        default: false,
    },
});

const $q = useQuasar();
const store = useStore();

// The command on its way, and the last status the board sent
const sending = ref(null);
const live_status = ref(null);

// A status belongs to the board it came from
watch(
    () => props.board.uuid,
    () => (live_status.value = null),
);

const send_command = async (command) => {
    sending.value = command;

    try {
        return await store.dispatch('boards/command', { uuid: props.board.uuid, command });
    } catch (error) {
        $q.notify({
            type: 'negative',
            message: error.response?.data?.message ?? `Couldn't reach ${props.board.name}.`,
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
        title: `Restart ${props.board.name}?`,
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

// Wi-Fi signal strength in words, from its RSSI in dBm
const signal_quality = (rssi) => (rssi >= -60 ? 'Strong' : rssi >= -70 ? 'Good' : rssi >= -80 ? 'Fair' : 'Weak');

// Wi-Fi signal icon, from its RSSI in dBm
const signal_icon = (rssi) =>
    rssi >= -60 ? 'sym_r_network_wifi' : rssi >= -70 ? 'sym_r_network_wifi_3_bar' : rssi >= -80 ? 'sym_r_network_wifi_2_bar' : 'sym_r_network_wifi_1_bar';

// A chip without a temperature sensor (the ESP32) sends no temperature
const live_facts = computed(() => {
    const status = live_status.value;

    if (!status) {
        return [];
    }

    return [
        { icon: 'sym_r_wifi', label: 'Wi-Fi network', value: status.ssid },
        { icon: signal_icon(status.rssi), label: 'Signal', value: `${signal_quality(status.rssi)} · ${status.rssi} dBm` },
        { icon: 'sym_r_timer', label: 'Uptime', value: format_uptime(status.uptime) },
        ...(status.temperature === undefined
            ? []
            : [{ icon: 'sym_r_thermostat', label: 'Chip temperature', value: `${Number(status.temperature).toFixed(1)} °C` }]),
    ];
});

const commands = [
    { name: 'ping', label: 'Ping', icon: 'sym_r_network_ping', run: ping },
    { name: 'status', label: 'Status', icon: 'sym_r_monitor_heart', run: show_status },
    { name: 'restart', label: 'Restart', icon: 'sym_r_restart_alt', run: restart, danger: true },
];
</script>

<template>
    <div class="board-commands">
        <div class="board-commands__actions">
            <button
                v-for="command in commands"
                :key="command.name"
                type="button"
                class="command"
                :class="{ 'command--danger tone-rose': command.danger, 'command--busy': sending === command.name }"
                :disabled="disabled || !!sending"
                @click="command.run"
            >
                <span class="command__icon">
                    <q-spinner v-if="sending === command.name" size="22px" />
                    <q-icon v-else :name="command.icon" size="22px" />
                </span>
                <span class="command__label">{{ command.label }}</span>
            </button>
        </div>

        <!-- What the board said about itself -->
        <dl v-if="live_facts.length" class="board-commands__facts">
            <div v-for="fact in live_facts" :key="fact.label" class="board-commands__fact">
                <q-icon :name="fact.icon" size="20px" class="board-commands__fact-icon" />
                <dt>{{ fact.label }}</dt>
                <dd class="ellipsis">{{ fact.value }}</dd>
            </div>
        </dl>
    </div>
</template>

<style scoped>
.board-commands {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.board-commands__actions {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
}

/* A tonal square with its icon in a circle over its name */
.command {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 14px 8px 12px;
    border: 0;
    border-radius: 20px;
    background: var(--md-surface);
    color: var(--md-on-surface);
    font: inherit;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        transform 0.15s ease;
}

.body--dark .command {
    background: var(--md-surface-container-highest);
}

.command:hover:not(:disabled) {
    background: color-mix(in srgb, var(--md-primary) 10%, var(--md-surface));
}

.body--dark .command:hover:not(:disabled) {
    background: color-mix(in srgb, var(--md-primary) 14%, var(--md-surface-container-highest));
}

.command:active:not(:disabled) {
    transform: scale(0.96);
}

.command:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.command:disabled {
    cursor: not-allowed;
}

.command:disabled:not(.command--busy) {
    opacity: 0.45;
}

.command__icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: var(--md-primary-container);
    color: var(--md-on-primary-container);
}

.command--danger .command__icon {
    background: var(--tone-container);
    color: var(--tone-on-container);
}

.command__label {
    font-size: 13px;
    font-weight: 500;
}

.board-commands__facts {
    margin: 0;
    padding: 4px 16px;
    border-radius: 18px;
    background: var(--md-surface);
}

.body--dark .board-commands__facts {
    background: var(--md-surface-container-highest);
}

.board-commands__fact {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 44px;
    font-size: 14px;
}

.board-commands__fact + .board-commands__fact {
    border-top: 1px solid var(--md-outline-variant);
}

.board-commands__fact-icon {
    flex: none;
    color: var(--md-on-surface-variant);
}

.board-commands__fact dt {
    flex: none;
    color: var(--md-on-surface-variant);
}

.board-commands__fact dd {
    flex: 1;
    min-width: 0;
    margin: 0;
    font-weight: 500;
    text-align: right;
}
</style>
