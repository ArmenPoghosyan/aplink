<script setup>
// A home's devices, grouped by room. On desktops the rooms are also listed
// beside the devices, to jump to one. A long press on a device opens its
// controls, or, for those who arrange the home, picks it up to move it.
import { computed, ref } from 'vue';
import { Head, router, usePoll } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeviceSheet from '@/Components/Devices/DeviceSheet.vue';
import DeviceTile from '@/Components/Devices/DeviceTile.vue';
import RoomNav from '@/Components/Homes/RoomNav.vue';
import { link_to } from '@/composables/use_link';
import { can_control, find_control, is_on, use_device_control } from '@/composables/use_devices';
import { use_reorder } from '@/composables/use_reorder';

const props = defineProps({
    home: {
        type: Object,
        required: true,
    },
    rooms: {
        type: Array,
        default: () => [],
    },
    devices: {
        type: Array,
        default: () => [],
    },
    device_types: {
        type: Object,
        default: () => ({}),
    },
    abilities: {
        type: Object,
        default: () => ({}),
    },
});

const { devices, set_state, set_states } = use_device_control(() => props.devices);

// States also change from Google Assistant, and boards go offline and come
// back. The homes in the header carry offline counts too.
usePoll(10000, { only: ['devices', 'homes'] });

const type_of = (device) =>
    props.device_types[device.type] ?? { name: 'Device', icon: 'sym_r_devices', tone: 'cyan' };

// Each room with its devices, then the devices without a room. With no rooms
// at all there is one untitled section of every device.
const sections = computed(() => {
    const room_ids = new Set(props.rooms.map((room) => room.id));
    const list = props.rooms.map((room) => ({
        key: `room-${room.id}`,
        name: room.name,
        devices: devices.value.filter((device) => device.room_id === room.id),
    }));
    const without_room = devices.value.filter((device) => !room_ids.has(device.room_id));

    if (!list.length) {
        return [{ key: 'devices', name: '', devices: without_room }];
    }

    if (without_room.length) {
        list.push({ key: 'no-room', name: 'Not in a room', devices: without_room });
    }

    return list;
});

const room_nav = computed(() => sections.value.filter((section) => section.name));

// A section's devices that can be switched on and off right now
const switchable = (section) =>
    section.devices.filter((device) => can_control(device) && find_control(device, props.abilities, 'toggle'));

// Whether "Turn on all" and "Turn off all" would each change something
const can_switch_all = (section, on) => {
    const devices = switchable(section);

    return devices.length > 1 && devices.some((device) => is_on(device, props.abilities) !== on);
};

// Each board gets one message for all of its devices, so they switch together
const switch_all = (section, on) =>
    set_states(
        Object.fromEntries(
            switchable(section)
                .filter((device) => is_on(device, props.abilities) !== on)
                .map((device) => [device.uuid, { [find_control(device, props.abilities, 'toggle').field]: on }]),
        ),
    );

// Device controls
const sheet_open = ref(false);
const selected_uuid = ref(null);
const selected_device = computed(() => devices.value.find((device) => device.uuid === selected_uuid.value) ?? null);

// The other devices driven by the selected device's board
const board_devices = computed(() =>
    selected_device.value
        ? devices.value.filter(
              (device) => device.board.uuid === selected_device.value.board.uuid && device.uuid !== selected_device.value.uuid,
          )
        : [],
);

const open_device = (device) => {
    selected_uuid.value = device.uuid;
    sheet_open.value = true;
};

// Moving devices around. The new order shows at once and is saved for everyone in the home.
const save_order = (section_key, uuids) => {
    const by_uuid = Object.fromEntries(devices.value.map((device) => [device.uuid, device]));
    const moved = uuids.map((uuid) => by_uuid[uuid]);

    // The section's devices take each other's places in the home's list
    devices.value = devices.value.map((device) => (uuids.includes(device.uuid) ? moved.shift() : device));

    router.patch(
        route('homes.devices.order', props.home.id),
        { devices: devices.value.map((device) => device.uuid) },
        { preserveState: true, preserveScroll: true, only: ['devices'] },
    );
};

// Let go without moving, the held device opens
const { dragging, start: pick_up, block_scroll } = use_reorder({
    on_drop: save_order,
    on_hold: (section_key, uuid) => open_device(devices.value.find((device) => device.uuid === uuid)),
});

const on_long_press = (section, device, x, y) => {
    if (!props.home.can_manage) {
        open_device(device);
        return;
    }

    pick_up(
        section.key,
        section.devices.map((section_device) => section_device.uuid),
        device.uuid,
        x,
        y,
    );
};

// A section's devices, in the order they're being dragged into
const shown_devices = (section) => {
    if (dragging.value?.list !== section.key) {
        return section.devices;
    }

    return dragging.value.keys
        .map((uuid) => section.devices.find((device) => device.uuid === uuid))
        .filter(Boolean);
};

// The device being moved, drawn under the pointer
const held_device = computed(() => {
    const uuid = dragging.value?.key;

    return uuid ? devices.value.find((device) => device.uuid === uuid) : null;
});

const held_style = computed(() => ({
    left: `${dragging.value.x - dragging.value.offset_x}px`,
    top: `${dragging.value.y - dragging.value.offset_y}px`,
    width: `${dragging.value.width}px`,
}));
</script>

<template>
    <AuthenticatedLayout>
        <Head :title="home.name" />

        <h1 class="md-headline">Devices</h1>

        <!-- No devices yet -->
        <div v-if="!devices.length" class="empty-state">
            <div class="empty-state__icon">
                <q-icon name="sym_r_devices_other" size="40px" />
            </div>
            <div class="md-title q-mt-lg">No devices yet</div>
            <div class="text-body1 text-muted q-mt-sm" style="max-width: 440px">
                Devices appear here once a board linked to your account is added to this home and connects.
            </div>
        </div>

        <div v-else class="devices-page" :class="{ 'devices-page--moving': dragging }">
            <aside v-if="room_nav.length" class="devices-page__rooms">
                <RoomNav :rooms="room_nav" />
            </aside>

            <div class="devices-page__sections">
                <div v-if="!rooms.length && home.can_manage" class="rooms-hint">
                    <q-icon name="sym_r_meeting_room" size="24px" />
                    <div class="col">
                        <div class="text-weight-medium">Organize by room</div>
                        <div class="text-body2">Put your devices in rooms to find them faster.</div>
                    </div>
                    <q-btn unelevated rounded no-caps class="btn-tonal" label="Add rooms" v-bind="link_to(route('homes.edit', home.id))" />
                </div>

                <section v-for="section in sections" :id="section.key" :key="section.key" class="room-section">
                    <header v-if="section.name" class="room-section__header">
                        <h2 class="room-section__title ellipsis">{{ section.name }}</h2>
                        <div class="row no-wrap" style="gap: 4px">
                            <q-btn
                                v-if="can_switch_all(section, true)"
                                flat
                                rounded
                                no-caps
                                dense
                                padding="4px 12px"
                                icon="sym_r_toggle_on"
                                label="Turn on all"
                                @click="switch_all(section, true)"
                            />
                            <q-btn
                                v-if="can_switch_all(section, false)"
                                flat
                                rounded
                                no-caps
                                dense
                                padding="4px 12px"
                                icon="sym_r_toggle_off"
                                label="Turn off all"
                                @click="switch_all(section, false)"
                            />
                        </div>
                    </header>

                    <TransitionGroup
                        v-if="section.devices.length"
                        tag="div"
                        name="device"
                        class="device-grid"
                        :data-reorder-list="section.key"
                        @touchmove="block_scroll"
                    >
                        <div
                            v-for="device in shown_devices(section)"
                            :key="device.uuid"
                            class="device-slot"
                            :class="{ 'device-slot--held': dragging?.key === device.uuid }"
                            :data-reorder-key="device.uuid"
                        >
                            <DeviceTile
                                :device="device"
                                :abilities="abilities"
                                :device_type="type_of(device)"
                                @open="open_device(device)"
                                @set-state="(changes) => set_state(device.uuid, changes)"
                                @long-press="(x, y) => on_long_press(section, device, x, y)"
                            />
                        </div>
                    </TransitionGroup>
                    <div v-else class="room-section__empty">No devices here yet.</div>
                </section>
            </div>
        </div>

        <!-- The device being moved, under the finger -->
        <Teleport to="body">
            <div v-if="held_device" class="held-device" :style="held_style">
                <DeviceTile :device="held_device" :abilities="abilities" :device_type="type_of(held_device)" />
            </div>
        </Teleport>

        <DeviceSheet
            v-model="sheet_open"
            :device="selected_device"
            :abilities="abilities"
            :device_types="device_types"
            :rooms="rooms"
            :can_manage="home.can_manage"
            :board_devices="board_devices"
            @set-state="(changes) => set_state(selected_uuid, changes)"
            @open-device="(uuid) => (selected_uuid = uuid)"
        />
    </AuthenticatedLayout>
</template>

<style scoped>
.devices-page {
    display: grid;
    gap: 32px;
    margin-top: 24px;
}

.devices-page__rooms {
    display: none;
}

/* Desktops: the rooms stay in view beside the devices */
@media (min-width: 1024px) {
    .devices-page {
        grid-template-columns: 240px minmax(0, 1fr);
        align-items: start;
        gap: 48px;
    }

    .devices-page__rooms {
        display: block;
        position: sticky;
        top: 96px;
    }
}

.devices-page__sections {
    display: flex;
    flex-direction: column;
    gap: 32px;
    min-width: 0;
    max-width: 1320px;
}

/* Clear of the fixed header when jumped to */
.room-section {
    scroll-margin-top: 88px;
}

.room-section__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 36px;
    margin-bottom: 16px;
}

.room-section__title {
    margin: 0;
    font-size: 16px;
    font-weight: 500;
    line-height: 1.4;
}

.room-section__empty {
    padding: 24px;
    border: 1px dashed var(--md-outline-variant);
    border-radius: 28px;
    color: var(--md-on-surface-variant);
    text-align: center;
}

/* Two to a row on phones */
.device-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

@media (min-width: 600px) {
    .device-grid {
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 24px;
    }
}

/* A device left alone on the last row of a phone takes the whole row */
@media (max-width: 599.98px) {
    .device-slot:last-child:nth-child(odd) {
        grid-column: 1 / -1;
    }
}

/* Moving devices: the others slide out of the way of the held one, whose
   place stays empty until it's let go */
.devices-page--moving {
    user-select: none;
    cursor: grabbing;
}

.device-move {
    transition: transform 0.25s cubic-bezier(0.2, 0, 0, 1);
}

.device-slot {
    min-width: 0;
    border-radius: 28px;
}

.device-slot--held {
    background: var(--md-surface-container-high);
}

.device-slot--held > * {
    visibility: hidden;
}

.held-device {
    position: fixed;
    z-index: 7000;
    pointer-events: none;
    transform: scale(1.04);
    border-radius: 36px;
    box-shadow:
        0 8px 24px rgb(0 0 0 / 0.18),
        0 2px 6px rgb(0 0 0 / 0.12);
}

@media (min-width: 600px) {
    .device-slot {
        border-radius: 36px;
    }
}

@media (max-width: 599.98px) {
    .held-device {
        border-radius: 28px;
    }
}

.rooms-hint {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding: 16px 20px;
    border-radius: 28px;
    background: var(--md-tertiary-container);
    color: var(--md-on-tertiary-container);
}

.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    margin-top: 24px;
    padding: 56px 24px;
    border-radius: 28px;
    background: var(--md-surface-container-low);
    text-align: center;
}

.empty-state__icon {
    display: grid;
    place-items: center;
    width: 88px;
    height: 88px;
    border-radius: 28px;
    background: var(--brand-gradient);
    color: #ffffff;
}
</style>
