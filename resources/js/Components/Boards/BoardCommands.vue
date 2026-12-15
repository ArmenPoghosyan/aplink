<script setup>
// Ping, Status and Restart for a board. The server waits for the board's
// answer, a few seconds at most, and a status shows what the board reported.
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { useQuasar } from 'quasar';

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
        const { data } = await axios.post(route(`boards.${command}`, props.board.uuid));

        return data;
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

// A chip without a temperature sensor (the ESP32) sends no temperature
const live_facts = computed(() => {
    const status = live_status.value;

    if (!status) {
        return [];
    }

    return [
        { label: 'Wi-Fi network', value: status.ssid },
        { label: 'Signal', value: `${signal_quality(status.rssi)} · ${status.rssi} dBm` },
        { label: 'Uptime', value: format_uptime(status.uptime) },
        ...(status.temperature === undefined
            ? []
            : [{ label: 'Chip temperature', value: `${Number(status.temperature).toFixed(1)} °C` }]),
    ];
});
</script>

<template>
    <div class="board-commands">
        <div class="board-commands__actions">
            <q-btn
                outline
                rounded
                no-caps
                color="primary"
                icon="sym_r_network_ping"
                label="Ping"
                :loading="sending === 'ping'"
                :disable="disabled || !!sending"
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
                :disable="disabled || !!sending"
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
                :disable="disabled || !!sending"
                @click="restart"
            />
        </div>

        <dl v-if="live_facts.length" class="board-commands__facts">
            <div v-for="fact in live_facts" :key="fact.label" class="board-commands__fact">
                <dt class="md-label text-muted">{{ fact.label }}</dt>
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

.board-commands__facts {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
    gap: 8px;
    margin: 0;
}

.board-commands__fact {
    padding: 12px 16px;
    border-radius: 16px;
    background: var(--md-surface-container-high);
}

.board-commands__fact dd {
    margin: 2px 0 0;
    font-weight: 500;
}
</style>
