<script setup>
// One of the user's boards: whether it's online, and when opened its details,
// its commands and every device it drives
import { computed, ref } from 'vue';
import { copyToClipboard, useQuasar } from 'quasar';
import { useStore } from 'vuex';
import BoardCommands from '@/Components/Boards/BoardCommands.vue';
import { is_active, last_seen_text, status_text, tone_of } from '@/composables/use_devices';
import { time_ago } from '@/composables/use_time';

const props = defineProps({
    board: {
        type: Object,
        required: true,
    },
});

const $q = useQuasar();
const store = useStore();

const abilities = computed(() => store.state.catalog.abilities);
const home = computed(() => store.getters['homes/find'](props.board.home_uuid));
const devices = computed(() => store.getters['devices/on_board'](props.board.uuid));

// Closed until opened, so the boards are easy to scan
const open = ref(false);

const subtitle = computed(() => [props.board.model, home.value?.name].filter(Boolean).join(' · '));

const connection = computed(() => {
    if (!props.board.is_online) {
        return `Offline · ${last_seen_text(props.board)}`;
    }

    // Without a check-in time the badge already says it all
    return props.board.last_active ? `Online · last check-in ${time_ago(props.board.last_active)}` : null;
});

const facts = computed(() => [
    { label: 'Model', value: props.board.model },
    { label: 'Home', value: home.value?.name ?? 'Not in a home' },
    { label: 'Hardware', value: props.board.hw_version },
    { label: 'Firmware', value: props.board.sw_version },
]);

// Why the commands are off, if they are
const commands_note = computed(() => {
    if (!home.value) {
        return 'Add this board to a home to send it commands.';
    }

    if (!props.board.can_manage) {
        return `Only the owners of ${home.value.name} can send it commands.`;
    }

    return props.board.is_online ? '' : 'Commands work again once the board is back online.';
});

const type_of = (device) => store.getters['catalog/type_of'](device);

const room_name = (device) => store.getters['homes/find_room'](device.room_uuid)?.name ?? 'No room';

const device_state = (device) => status_text(device, abilities.value) || type_of(device).name;

const copy_mac_address = () => {
    copyToClipboard(props.board.mac_address).then(() =>
        $q.notify({ message: 'MAC address copied.', icon: 'sym_r_content_copy' }),
    );
};
</script>

<template>
    <article class="board-card" :class="{ 'board-card--open': open }">
        <button type="button" class="board-card__head" :aria-expanded="open" @click="open = !open">
            <span class="board-card__icon"><q-icon name="sym_r_developer_board" size="24px" /></span>

            <span class="board-card__title">
                <span class="board-card__name ellipsis">{{ board.name }}</span>
                <span class="board-card__subtitle ellipsis">{{ subtitle }}</span>
            </span>

            <span class="board-card__badge" :class="board.is_online ? 'board-card__badge--online' : 'tone-amber'">
                <span class="board-card__dot" />
                {{ board.is_online ? 'Online' : 'Offline' }}
            </span>

            <q-icon name="sym_r_expand_more" size="24px" class="board-card__chevron" />
        </button>

        <q-slide-transition>
            <div v-if="open" class="board-card__body">
                <div v-if="connection" class="text-body2 text-muted">{{ connection }}</div>

                <dl class="board-card__facts">
                    <div v-for="fact in facts" :key="fact.label" class="board-card__fact">
                        <dt class="md-label text-muted">{{ fact.label }}</dt>
                        <dd class="ellipsis">{{ fact.value }}</dd>
                    </div>
                    <div class="board-card__fact board-card__fact--mac">
                        <div class="col" style="min-width: 0">
                            <dt class="md-label text-muted">MAC address</dt>
                            <dd class="board-card__mono ellipsis">{{ board.mac_address }}</dd>
                        </div>
                        <q-btn flat round dense icon="sym_r_content_copy" aria-label="Copy MAC address" @click="copy_mac_address" />
                    </div>
                </dl>

                <section>
                    <h3 class="board-card__heading">Commands</h3>
                    <BoardCommands :board="board" :disabled="!!commands_note" />
                    <div v-if="commands_note" class="text-body2 text-muted q-mt-sm">{{ commands_note }}</div>
                </section>

                <section>
                    <h3 class="board-card__heading">Devices · {{ devices.length }}</h3>

                    <div v-if="devices.length" class="board-devices">
                        <div class="board-devices__labels" aria-hidden="true">
                            <span>Device</span>
                            <span>Room</span>
                            <span>State</span>
                        </div>

                        <div role="list">
                            <div v-for="device in devices" :key="device.uuid" role="listitem" class="board-device">
                                <q-icon :name="type_of(device).icon" size="22px" class="board-device__icon" />
                                <div class="board-device__name">
                                    <div class="ellipsis">{{ device.name }}</div>
                                    <div class="board-device__type ellipsis">
                                        {{ type_of(device).name }}<span class="board-device__room-inline"> · {{ room_name(device) }}</span>
                                    </div>
                                </div>
                                <div class="board-device__room ellipsis">{{ room_name(device) }}</div>
                                <span
                                    class="board-device__state"
                                    :class="[
                                        `tone-${tone_of(device, type_of(device))}`,
                                        { 'board-device__state--active': device.is_online && is_active(device, abilities) },
                                    ]"
                                >
                                    {{ device_state(device) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div v-else class="text-body2 text-muted">This board hasn't reported any devices yet.</div>
                </section>
            </div>
        </q-slide-transition>
    </article>
</template>

<style scoped>
.board-card {
    border-radius: 28px;
    background: var(--md-surface-container-low);
    transition: background-color 0.2s ease;
}

.body--dark .board-card {
    background: var(--md-surface-container);
}

.board-card__head {
    display: flex;
    align-items: center;
    gap: 16px;
    width: 100%;
    min-height: 80px;
    padding: 12px 20px 12px 16px;
    border: 0;
    border-radius: 28px;
    background: transparent;
    color: var(--md-on-surface);
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.board-card__head:hover {
    background: color-mix(in srgb, var(--md-on-surface) 5%, transparent);
}

.board-card__head:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.board-card__icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 48px;
    height: 48px;
    border-radius: 16px;
    background: var(--md-secondary-container);
    color: var(--md-on-secondary-container);
}

.board-card__title {
    display: flex;
    flex-direction: column;
    flex: 1;
    min-width: 0;
}

.board-card__name {
    font-size: 16px;
    font-weight: 500;
}

.board-card__subtitle {
    font-size: 14px;
    color: var(--md-on-surface-variant);
}

.board-card__badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex: none;
    height: 28px;
    padding: 0 12px;
    border-radius: 14px;
    background: var(--tone-container);
    color: var(--tone-on-container);
    font-size: 13px;
    font-weight: 500;
}

.board-card__badge--online {
    background: color-mix(in srgb, #22c55e 16%, transparent);
    color: var(--md-on-surface);
}

.board-card__dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: currentColor;
}

.board-card__badge--online .board-card__dot {
    background: #22c55e;
}

.board-card__chevron {
    flex: none;
    color: var(--md-on-surface-variant);
    transition: transform 0.3s cubic-bezier(0.2, 0, 0, 1);
}

.board-card--open .board-card__chevron {
    transform: rotate(180deg);
}

.board-card__body {
    display: flex;
    flex-direction: column;
    gap: 24px;
    padding: 4px 20px 24px;
}

.board-card__heading {
    margin: 0 0 12px;
    font-size: 14px;
    font-weight: 500;
    color: var(--md-on-surface-variant);
}

.board-card__facts {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 8px;
    margin: 0;
}

.board-card__fact {
    min-width: 0;
    padding: 12px 16px;
    border-radius: 16px;
    background: var(--md-surface);
}

.board-card__fact dd {
    margin: 2px 0 0;
    font-weight: 500;
}

.board-card__fact--mac {
    display: flex;
    align-items: center;
    gap: 8px;
    padding-right: 8px;
}

.board-card__mono {
    font-family: ui-monospace, 'Cascadia Mono', 'SF Mono', Menlo, monospace;
    letter-spacing: 0.02em;
}

/* Devices: a list that lines up in columns, with labels over them on wider screens */
.board-devices {
    border-radius: 20px;
    background: var(--md-surface);
    overflow: hidden;
}

.board-devices__labels {
    display: none;
}

.board-device {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 14px;
    min-height: 64px;
    padding: 8px 16px;
}

.board-device + .board-device {
    border-top: 1px solid var(--md-outline-variant);
}

.board-device__icon {
    color: var(--md-on-surface-variant);
}

.board-device__name {
    min-width: 0;
    font-weight: 500;
}

.board-device__type {
    font-size: 13px;
    font-weight: 400;
    color: var(--md-on-surface-variant);
}

.board-device__room {
    display: none;
    min-width: 0;
    color: var(--md-on-surface-variant);
}

.board-device__state {
    justify-self: end;
    max-width: 160px;
    overflow: hidden;
    padding: 4px 12px;
    border-radius: 14px;
    background: var(--md-surface-container-high);
    color: var(--md-on-surface-variant);
    font-size: 13px;
    font-weight: 500;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.board-device__state--active {
    background: var(--tone-container);
    color: var(--tone-on-container);
}

@media (min-width: 600px) {
    .board-devices__labels,
    .board-device {
        grid-template-columns: 22px minmax(0, 1fr) minmax(0, 180px) 150px;
    }

    .board-devices__labels {
        display: grid;
        gap: 14px;
        padding: 12px 16px 4px;
        font-size: 12px;
        font-weight: 500;
        color: var(--md-on-surface-variant);
    }

    .board-devices__labels span:first-child {
        grid-column: 1 / 3;
    }

    .board-devices__labels span:last-child {
        justify-self: end;
    }

    .board-device__room {
        display: block;
    }

    .board-device__room-inline {
        display: none;
    }
}
</style>
