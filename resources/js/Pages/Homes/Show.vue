<script setup>
// A home's devices and scenes, grouped by room. On desktops the rooms are also
// listed beside them, to jump to one. A long press on a device opens its
// controls, or, for those who arrange the home, picks it up to move it. They
// move scenes and groups the same way, and drop a device or a scene on another
// to make a group of them, or on a group to put it in. A group is a tile that
// opens, as wide as the room, to show what's in it.
import { computed, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeviceSheet from '@/Components/Devices/DeviceSheet.vue';
import DeviceTile from '@/Components/Devices/DeviceTile.vue';
import GroupDialog from '@/Components/Groups/GroupDialog.vue';
import GroupPanel from '@/Components/Groups/GroupPanel.vue';
import GroupTile from '@/Components/Groups/GroupTile.vue';
import RoomNav from '@/Components/Homes/RoomNav.vue';
import SwitchAll from '@/Components/Homes/SwitchAll.vue';
import SceneTile from '@/Components/Scenes/SceneTile.vue';
import { link_to } from '@/composables/use_link';
import { use_reorder } from '@/composables/use_reorder';

const props = defineProps({
    home_uuid: {
        type: String,
        required: true,
    },
});

const $q = useQuasar();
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
const groups = computed(() => store.getters['groups/in_home'](props.home_uuid));

const items_of = (group) => store.getters['groups/items_of'](group.uuid);

// A device or scene whose group is gone, deleted on another page, is among the others
const group_uuids = computed(() => new Set(groups.value.map((group) => group.uuid)));
const in_group = (item) => group_uuids.value.has(item.group_uuid);

// Where they were dragged to, then the others by name
const by_position = (a, b) => (a.position ?? Infinity) - (b.position ?? Infinity) || a.name.localeCompare(b.name);

// A section of the page: its room, its devices, and its tiles, which are its
// devices, scenes and groups mixed, in their order, without what's in the
// groups. `in_section(room_uuid)` says what's in it.
const make_section = (key, name, room_uuid, in_section) => {
    const section_devices = devices.value.filter((device) => in_section(device.room_uuid));
    const section_scenes = scenes.value.filter((scene) => in_section(scene.room_uuid));
    const section_groups = groups.value.filter((group) => in_section(group.room_uuid));
    const loose = [...section_devices, ...section_scenes].filter((item) => !in_group(item));

    return { key, name, room_uuid, devices: section_devices, tiles: [...loose, ...section_groups].sort(by_position) };
};

// Each room, then what's in no room. With no rooms at all there is one
// untitled section of everything.
const sections = computed(() => {
    const room_uuids = new Set(rooms.value.map((room) => room.uuid));
    const list = rooms.value.map((room) =>
        make_section(`room-${room.uuid}`, room.name, room.uuid, (room_uuid) => room_uuid === room.uuid),
    );
    const without_room = make_section('no-room', 'Not in a room', null, (room_uuid) => !room_uuids.has(room_uuid));

    if (!list.length) {
        return [{ ...without_room, key: 'devices', name: '' }];
    }

    if (without_room.tiles.length) {
        list.push(without_room);
    }

    return list;
});

const room_nav = computed(() => sections.value.filter((section) => section.name));

// The groups open on this page, by uuid
const open_groups = ref({});
const toggle_group = (group) => (open_groups.value[group.uuid] = !open_groups.value[group.uuid]);

// Device controls
const sheet_open = ref(false);
const selected_uuid = ref(null);
const selected_device = computed(() => store.getters['devices/find'](selected_uuid.value));

const open_device = (device) => {
    selected_uuid.value = device.uuid;
    sheet_open.value = true;
};

// Making or editing a group
const group_dialog = ref({ open: false, group: null, room_uuid: null, items: [] });

const edit_group = (group) => (group_dialog.value = { open: true, group, room_uuid: group.room_uuid, items: [] });

// Each section is a list of its tiles, and each open group a list of what's in it
const group_list = (group) => `group-${group.uuid}`;

// The order of the whole home, every section as it's shown and what's in each
// group right after it, with the `list` that was moved in its new order
const home_order = (list, keys) => {
    const order_of = (list_key, uuids) => (list_key === list ? keys : uuids);

    return sections.value.flatMap((section) =>
        order_of(section.key, section.tiles.map((tile) => tile.uuid)).flatMap((uuid) => {
            const group = store.getters['groups/find'](uuid);

            return group ? [uuid, ...order_of(group_list(group), items_of(group).map((item) => item.uuid))] : [uuid];
        }),
    );
};

// Dropped on a group, a device or a scene goes into it. Dropped on another, the
// two make a new group, named in the dialog.
const merge = async (list, uuid, target_uuid) => {
    const group = store.getters['groups/find'](target_uuid);

    if (!group) {
        const section = sections.value.find((each) => each.key === list);

        group_dialog.value = { open: true, group: null, room_uuid: section.room_uuid, items: [target_uuid, uuid] };
        return;
    }

    try {
        await store.dispatch('groups/update', {
            uuid: group.uuid,
            changes: { items: [...items_of(group).map((item) => item.uuid), uuid] },
        });
        $q.notify({ icon: 'sym_r_folder', message: `Added to ${group.name}.` });
    } catch {
        $q.notify({ type: 'negative', message: `Couldn't add it to ${group.name}. Try again.` });
    }
};

// Moving devices, scenes and groups around. The list's tiles take each other's
// places at once, and the order of the whole home is saved for everyone in it.
// Let go without moving, a held device or closed group opens.
const { dragging, start: pick_up, block_scroll } = use_reorder({
    on_drop: (list, uuids) => store.dispatch('homes/order', { home_uuid: props.home_uuid, uuids: home_order(list, uuids) }),
    on_hold: (list, uuid) => {
        const device = store.getters['devices/find'](uuid);
        const group = store.getters['groups/find'](uuid);

        if (device) {
            open_device(device);
        } else if (group && !open_groups.value[uuid]) {
            toggle_group(group);
        }
    },
    // Into a group in a room, not a group into anything
    can_merge: (list, uuid) => !list.startsWith('group-') && !store.getters['groups/find'](uuid),
    on_merge: merge,
});

// `tile` is a device, a scene or a group, held in the `list` of `tiles`
const on_long_press = (list, tiles, tile, x, y) => {
    if (!home.value?.can_manage) {
        // Only a device has controls to open
        if (!tile.is_scene && !tile.is_group) {
            open_device(tile);
        }

        return;
    }

    pick_up(
        list,
        tiles.map((each) => each.uuid),
        tile.uuid,
        x,
        y,
    );
};

// A list's tiles, in the order they're being dragged into
const shown = (list, tiles) => {
    if (dragging.value?.list !== list) {
        return tiles;
    }

    return dragging.value.keys.map((uuid) => tiles.find((tile) => tile.uuid === uuid)).filter(Boolean);
};

const slot_class = (tile) => ({
    'device-slot--held': dragging.value?.key === tile.uuid,
    'device-slot--target': dragging.value?.merge_target === tile.uuid,
    'device-slot--open': tile.is_group && open_groups.value[tile.uuid],
});

// The device, scene or group being moved, drawn under the pointer
const held_tile = computed(() => {
    const uuid = dragging.value?.key;

    if (!uuid) {
        return null;
    }

    return store.getters['devices/find'](uuid) ?? store.getters['automations/find'](uuid) ?? store.getters['groups/find'](uuid);
});

// An open group is drawn closed, about as big as a device, under the pointer
const held_style = computed(() => {
    const { x, y, offset_x, offset_y, width } = dragging.value;
    const is_group = held_tile.value?.is_group;

    return {
        left: `${x - (is_group ? Math.min(offset_x, 300) : offset_x)}px`,
        top: `${y - (is_group ? Math.min(offset_y, 48) : offset_y)}px`,
        width: `${is_group ? Math.min(width, 360) : width}px`,
    };
});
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
                        <SwitchAll :devices="section.devices" />
                    </header>

                    <TransitionGroup
                        v-if="section.tiles.length"
                        tag="div"
                        name="device"
                        class="device-grid"
                        :data-reorder-list="section.key"
                        @touchmove="block_scroll"
                    >
                        <div
                            v-for="tile in shown(section.key, section.tiles)"
                            :key="tile.uuid"
                            class="device-slot"
                            :class="slot_class(tile)"
                            :data-reorder-key="tile.uuid"
                        >
                            <!-- An open group, with its own list of what's in it -->
                            <GroupPanel
                                v-if="tile.is_group && open_groups[tile.uuid]"
                                :group="tile"
                                :items="items_of(tile)"
                                :can_manage="home?.can_manage"
                                @close="toggle_group(tile)"
                                @edit="edit_group(tile)"
                                @long-press="(x, y) => on_long_press(section.key, section.tiles, tile, x, y)"
                            >
                                <TransitionGroup
                                    tag="div"
                                    name="device"
                                    class="device-grid"
                                    :data-reorder-list="group_list(tile)"
                                    @touchmove="block_scroll"
                                >
                                    <div
                                        v-for="item in shown(group_list(tile), items_of(tile))"
                                        :key="item.uuid"
                                        class="device-slot"
                                        :class="slot_class(item)"
                                        :data-reorder-key="item.uuid"
                                    >
                                        <SceneTile
                                            v-if="item.is_scene"
                                            :scene="item"
                                            @long-press="(x, y) => on_long_press(group_list(tile), items_of(tile), item, x, y)"
                                        />
                                        <DeviceTile
                                            v-else
                                            :device="item"
                                            @open="open_device(item)"
                                            @long-press="(x, y) => on_long_press(group_list(tile), items_of(tile), item, x, y)"
                                        />
                                    </div>
                                </TransitionGroup>
                            </GroupPanel>
                            <GroupTile
                                v-else-if="tile.is_group"
                                :group="tile"
                                :items="items_of(tile)"
                                @open="toggle_group(tile)"
                                @long-press="(x, y) => on_long_press(section.key, section.tiles, tile, x, y)"
                            />
                            <SceneTile
                                v-else-if="tile.is_scene"
                                :scene="tile"
                                @long-press="(x, y) => on_long_press(section.key, section.tiles, tile, x, y)"
                            />
                            <DeviceTile
                                v-else
                                :device="tile"
                                @open="open_device(tile)"
                                @long-press="(x, y) => on_long_press(section.key, section.tiles, tile, x, y)"
                            />
                        </div>
                    </TransitionGroup>
                    <div v-else class="room-section__empty">No devices here yet.</div>
                </section>
            </div>
        </div>

        <!-- The device, scene or group being moved, under the finger -->
        <Teleport to="body">
            <div v-if="held_tile" class="held-device" :style="held_style">
                <GroupTile v-if="held_tile.is_group" :group="held_tile" :items="items_of(held_tile)" />
                <SceneTile v-else-if="held_tile.is_scene" :scene="held_tile" />
                <DeviceTile v-else :device="held_tile" />
            </div>
        </Teleport>

        <DeviceSheet v-model="sheet_open" :device="selected_device" @open-device="(uuid) => (selected_uuid = uuid)" />

        <GroupDialog
            v-model="group_dialog.open"
            :home_uuid="home_uuid"
            :room_uuid="group_dialog.room_uuid"
            :group="group_dialog.group"
            :items="group_dialog.items"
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

/* Devices and scenes alike, two to a row on phones */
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

/* A tile left alone on the last row of a phone takes the whole row */
@media (max-width: 599.98px) {
    .device-slot:last-child:nth-child(odd) {
        grid-column: 1 / -1;
    }
}

/* An open group takes a row of its own */
.device-slot--open {
    grid-column: 1 / -1;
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

/* Held over for a moment: letting go drops the moved tile into it */
.device-slot--target {
    outline: 3px solid var(--md-primary);
    outline-offset: 3px;
    transform: scale(0.96);
    transition: transform 0.2s cubic-bezier(0.2, 0, 0, 1);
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
