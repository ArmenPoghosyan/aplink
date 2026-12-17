<script setup>
// A home's devices and scenes, grouped by room. On desktops the rooms are also
// listed beside them, to jump to one. A long press on a device opens its
// controls, or, for those who arrange the home, picks it up to move it. They
// move scenes the same way.
import { computed, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useStore } from 'vuex';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeviceSheet from '@/Components/Devices/DeviceSheet.vue';
import DeviceTile from '@/Components/Devices/DeviceTile.vue';
import RoomNav from '@/Components/Homes/RoomNav.vue';
import SceneTile from '@/Components/Scenes/SceneTile.vue';
import { link_to } from '@/composables/use_link';
import { can_control, find_control, is_on } from '@/composables/use_devices';
import { use_reorder } from '@/composables/use_reorder';

const props = defineProps({
    home_uuid: {
        type: String,
        required: true,
    },
});

const store = useStore();

// The header switches from the home on show
watch(
    () => props.home_uuid,
    (uuid) => store.commit('homes/set_current', uuid),
    { immediate: true },
);

const home = computed(() => store.getters['homes/find'](props.home_uuid));
const rooms = computed(() => store.getters['homes/rooms_of'](props.home_uuid));
const devices = computed(() => store.getters['devices/in_home'](props.home_uuid));
const scenes = computed(() => store.getters['automations/scenes_in_home'](props.home_uuid));
const abilities = computed(() => store.state.catalog.abilities);

// Where they were dragged to, then the others by name
const by_position = (a, b) => (a.position ?? Infinity) - (b.position ?? Infinity) || a.name.localeCompare(b.name);

// A section of the page: its devices, and its tiles, which are its devices and
// scenes mixed, in their order. `in_section(room_uuid)` says what's in it.
const make_section = (key, name, in_section) => {
    const section_devices = devices.value.filter((device) => in_section(device.room_uuid));
    const section_scenes = scenes.value.filter((scene) => in_section(scene.room_uuid));

    return {
        key,
        name,
        devices: section_devices,
        has_scenes: section_scenes.length > 0,
        tiles: [...section_devices, ...section_scenes].sort(by_position),
    };
};

// Each room, then what's in no room. With no rooms at all there is one
// untitled section of everything.
const sections = computed(() => {
    const room_uuids = new Set(rooms.value.map((room) => room.uuid));
    const list = rooms.value.map((room) => make_section(`room-${room.uuid}`, room.name, (room_uuid) => room_uuid === room.uuid));
    const without_room = make_section('no-room', 'Not in a room', (room_uuid) => !room_uuids.has(room_uuid));

    if (!list.length) {
        return [{ ...without_room, key: 'devices', name: '' }];
    }

    if (without_room.tiles.length) {
        list.push(without_room);
    }

    return list;
});

const room_nav = computed(() => sections.value.filter((section) => section.name));

// A section's devices that can be switched on and off right now
const switchable = (section) =>
    section.devices.filter((device) => can_control(device) && find_control(device, abilities.value, 'toggle'));

// Whether "Turn on all" and "Turn off all" would each change something
const can_switch_all = (section, on) => {
    const devices = switchable(section);

    return devices.length > 1 && devices.some((device) => is_on(device, abilities.value) !== on);
};

// Each board gets one message for all of its devices, so they switch together
const switch_all = (section, on) =>
    store.dispatch(
        'devices/set_states',
        Object.fromEntries(
            switchable(section)
                .filter((device) => is_on(device, abilities.value) !== on)
                .map((device) => [device.uuid, { [find_control(device, abilities.value, 'toggle').field]: on }]),
        ),
    );

// Device controls
const sheet_open = ref(false);
const selected_uuid = ref(null);
const selected_device = computed(() => store.getters['devices/find'](selected_uuid.value));

const open_device = (device) => {
    selected_uuid.value = device.uuid;
    sheet_open.value = true;
};

// Moving devices and scenes around. The section's tiles take each other's
// places at once, and the order of the whole home, every section as it's
// shown, is saved for everyone in it. Let go without moving, a held device
// opens.
const { dragging, start: pick_up, block_scroll } = use_reorder({
    on_drop: (section_key, uuids) =>
        store.dispatch('homes/order', {
            home_uuid: props.home_uuid,
            uuids: sections.value.flatMap((section) =>
                section.key === section_key ? uuids : section.tiles.map((tile) => tile.uuid),
            ),
        }),
    on_hold: (section_key, uuid) => {
        const device = store.getters['devices/find'](uuid);

        if (device) {
            open_device(device);
        }
    },
});

// `tile` is a device or a scene
const on_long_press = (section, tile, x, y) => {
    if (!home.value?.can_manage) {
        // A scene has no controls to open
        if (!tile.is_scene) {
            open_device(tile);
        }

        return;
    }

    pick_up(
        section.key,
        section.tiles.map((section_tile) => section_tile.uuid),
        tile.uuid,
        x,
        y,
    );
};

// A section's tiles, in the order they're being dragged into
const shown_tiles = (section) => {
    if (dragging.value?.list !== section.key) {
        return section.tiles;
    }

    return dragging.value.keys
        .map((uuid) => section.tiles.find((tile) => tile.uuid === uuid))
        .filter(Boolean);
};

// The device or scene being moved, drawn under the pointer
const held_tile = computed(() => {
    const uuid = dragging.value?.key;

    return uuid ? (store.getters['devices/find'](uuid) ?? store.getters['automations/find'](uuid)) : null;
});

const held_style = computed(() => ({
    left: `${dragging.value.x - dragging.value.offset_x}px`,
    top: `${dragging.value.y - dragging.value.offset_y}px`,
    width: `${dragging.value.width}px`,
}));
</script>

<template>
    <AuthenticatedLayout>
        <Head :title="home?.name" />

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
                <div v-if="!rooms.length && home?.can_manage" class="rooms-hint">
                    <q-icon name="sym_r_meeting_room" size="24px" />
                    <div class="col">
                        <div class="text-weight-medium">Organize by room</div>
                        <div class="text-body2">Put your devices in rooms to find them faster.</div>
                    </div>
                    <q-btn unelevated rounded no-caps class="btn-tonal" label="Add rooms" v-bind="link_to(route('homes.edit', home_uuid))" />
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
                        v-if="section.tiles.length"
                        tag="div"
                        name="device"
                        class="device-grid"
                        :class="{ 'device-grid--devices-only': !section.has_scenes }"
                        :data-reorder-list="section.key"
                        @touchmove="block_scroll"
                    >
                        <div
                            v-for="tile in shown_tiles(section)"
                            :key="tile.uuid"
                            class="device-slot"
                            :class="{ 'device-slot--scene': tile.is_scene, 'device-slot--held': dragging?.key === tile.uuid }"
                            :data-reorder-key="tile.uuid"
                        >
                            <SceneTile
                                v-if="tile.is_scene"
                                :scene="tile"
                                @long-press="(x, y) => on_long_press(section, tile, x, y)"
                            />
                            <DeviceTile
                                v-else
                                :device="tile"
                                @open="open_device(tile)"
                                @long-press="(x, y) => on_long_press(section, tile, x, y)"
                            />
                        </div>
                    </TransitionGroup>
                    <div v-else class="room-section__empty">No devices here yet.</div>
                </section>
            </div>
        </div>

        <!-- The device or scene being moved, under the finger -->
        <Teleport to="body">
            <div v-if="held_tile" class="held-device" :class="{ 'held-device--scene': held_tile.is_scene }" :style="held_style">
                <SceneTile v-if="held_tile.is_scene" :scene="held_tile" />
                <DeviceTile v-else :device="held_tile" />
            </div>
        </Teleport>

        <DeviceSheet v-model="sheet_open" :device="selected_device" @open-device="(uuid) => (selected_uuid = uuid)" />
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

/* A device takes two columns and a scene one, so two scenes are as wide as a
   device. Two devices to a row on phones. */
.device-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}

/* The columns come in pairs, so a row is always whole devices wide */
@media (min-width: 600px) {
    .device-grid {
        grid-template-columns: repeat(auto-fill, minmax(138px, 1fr) minmax(138px, 1fr));
        gap: 24px;
    }
}

.device-slot {
    grid-column: span 2;
}

.device-slot--scene {
    grid-column: span 1;
}

/* A device left alone on the last row of a phone takes the whole row */
@media (max-width: 599.98px) {
    .device-grid--devices-only .device-slot:last-child:nth-child(odd) {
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

/* A scene's place and the held scene take its tile's corners */
.device-slot--scene,
.held-device--scene {
    border-radius: 28px;
}

@media (max-width: 599.98px) {
    .device-slot--scene,
    .held-device--scene {
        border-radius: 24px;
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
