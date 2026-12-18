<script setup>
// A home's devices and scenes, grouped by room. On desktops the rooms are also
// listed beside them, to jump to one, and sit side by side where they fit.
// Each room's tiles, and each open group's, are on a grid four cells wide,
// where each tile is as big as it was made and stays where it was put, for
// everyone in the home (lib/tile_layout.js). A long press on a device opens
// its controls, or, for those who arrange the home, picks it up to move it;
// let go without moving it, it shows how big it is, to make it bigger or
// smaller. They move scenes and groups the same way, and drop a device or a
// scene on another to make a group of them, or on a group to put it in. A
// group's panel opens under its tile, as wide as the room, to show what's in it.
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
import TileGrid from '@/Components/Homes/TileGrid.vue';
import TileSizeDialog from '@/Components/Homes/TileSizeDialog.vue';
import SceneTile from '@/Components/Scenes/SceneTile.vue';
import { link_to } from '@/composables/use_link';
import { use_reorder } from '@/composables/use_reorder';
import { lay_out, resize } from '@/lib/tile_layout';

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

// Where they were dragged to, then the others by name: the order those never
// put anywhere on their grid fill it in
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

// Each section is a list of its tiles, and each open group a list of what's in
// it, each on its own grid: its room's or group's uuid, null for what's in no room
const group_list = (group) => `group-${group.uuid}`;

const list_of = (list) => {
    const section = sections.value.find((each) => each.key === list);

    if (section) {
        return { grid: section.room_uuid, tiles: section.tiles };
    }

    const group = store.getters['groups/find'](list.replace('group-', ''));

    return group ? { grid: group.uuid, tiles: items_of(group) } : { grid: null, tiles: [] };
};

// Where a list's tiles are on its grid now
const layout_of = (list) => {
    const { grid, tiles } = list_of(list);

    return lay_out(tiles, grid);
};

// Where a list's tiles are, saved for everyone in the home
const save_layout = (list, layout) =>
    store.dispatch('homes/layout', { home_uuid: props.home_uuid, grid: list_of(list).grid, layout });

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

// The tile whose size is shown, and the list it's in: { list, uuid }
const sizing = ref(null);

const sized_tile = computed(() =>
    sizing.value ? (list_of(sizing.value.list).tiles.find((tile) => tile.uuid === sizing.value.uuid) ?? null) : null,
);
const sized_place = computed(() => (sized_tile.value ? layout_of(sizing.value.list)[sized_tile.value.uuid] : null));

const set_size = (w, h) => save_layout(sizing.value.list, resize(layout_of(sizing.value.list), sizing.value.uuid, w, h));

// Moving devices, scenes and groups around their grids, saved for everyone in
// the home. Let go without moving, a held tile shows its size.
const { dragging, start: pick_up, block_scroll } = use_reorder({
    layout_of,
    on_drop: save_layout,
    on_hold: (list, uuid) => (sizing.value = { list, uuid }),
    // Into a group in a room, not a group into anything
    can_merge: (list, uuid) => !list.startsWith('group-') && !store.getters['groups/find'](uuid),
    on_merge: merge,
});

// `tile` is a device, a scene or a group, held in `list`
const on_long_press = (list, tile, x, y) => {
    if (!home.value?.can_manage) {
        // Only a device has controls to open
        if (!tile.is_scene && !tile.is_group) {
            open_device(tile);
        }

        return;
    }

    pick_up(list, tile.uuid, x, y);
};

// A list's tiles as they're shown: where they are, or where they're being
// moved to, and its open groups, which close while one of its tiles is moved
const shown_layout = (list, grid, tiles) => (dragging.value?.list === list ? dragging.value.layout : lay_out(tiles, grid));
const shown_open = (list) => (dragging.value?.list === list ? {} : open_groups.value);
const held_in = (list) => (dragging.value?.list === list ? dragging.value.key : null);
const target_in = (list) => (dragging.value?.list === list ? dragging.value.merge_target : null);

// The device, scene or group being moved, drawn under the pointer
const held_tile = computed(() => {
    const uuid = dragging.value?.key;

    if (!uuid) {
        return null;
    }

    return store.getters['devices/find'](uuid) ?? store.getters['automations/find'](uuid) ?? store.getters['groups/find'](uuid);
});

// As big as it is on its grid
const held_style = computed(() => {
    const { x, y, offset_x, offset_y, width, height } = dragging.value;

    return {
        left: `${x - offset_x}px`,
        top: `${y - offset_y}px`,
        width: `${width}px`,
        height: `${height}px`,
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

                    <TileGrid
                        v-if="section.tiles.length"
                        :list="section.key"
                        :tiles="section.tiles"
                        :layout="shown_layout(section.key, section.room_uuid, section.tiles)"
                        :open_groups="shown_open(section.key)"
                        :held="held_in(section.key)"
                        :merge_target="target_in(section.key)"
                        @touchmove="block_scroll"
                    >
                        <template #tile="{ tile }">
                            <GroupTile
                                v-if="tile.is_group"
                                :group="tile"
                                :items="items_of(tile)"
                                :open="Boolean(open_groups[tile.uuid])"
                                @open="toggle_group(tile)"
                                @long-press="(x, y) => on_long_press(section.key, tile, x, y)"
                            />
                            <SceneTile
                                v-else-if="tile.is_scene"
                                :scene="tile"
                                @long-press="(x, y) => on_long_press(section.key, tile, x, y)"
                            />
                            <DeviceTile
                                v-else
                                :device="tile"
                                @open="open_device(tile)"
                                @long-press="(x, y) => on_long_press(section.key, tile, x, y)"
                            />
                        </template>

                        <!-- An open group, with its own grid of what's in it -->
                        <template #panel="{ group }">
                            <GroupPanel
                                :group="group"
                                :items="items_of(group)"
                                :can_manage="home?.can_manage"
                                @close="toggle_group(group)"
                                @edit="edit_group(group)"
                            >
                                <TileGrid
                                    :list="group_list(group)"
                                    :tiles="items_of(group)"
                                    :layout="shown_layout(group_list(group), group.uuid, items_of(group))"
                                    :held="held_in(group_list(group))"
                                    :merge_target="target_in(group_list(group))"
                                    @touchmove="block_scroll"
                                >
                                    <template #tile="{ tile: item }">
                                        <SceneTile
                                            v-if="item.is_scene"
                                            :scene="item"
                                            @long-press="(x, y) => on_long_press(group_list(group), item, x, y)"
                                        />
                                        <DeviceTile
                                            v-else
                                            :device="item"
                                            @open="open_device(item)"
                                            @long-press="(x, y) => on_long_press(group_list(group), item, x, y)"
                                        />
                                    </template>
                                </TileGrid>
                            </GroupPanel>
                        </template>
                    </TileGrid>
                    <div v-else class="room-section__empty">No devices here yet.</div>
                </section>
            </div>
        </div>

        <!-- The device, scene or group being moved, under the finger -->
        <Teleport to="body">
            <div v-if="held_tile" class="held-tile" :style="held_style">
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

        <TileSizeDialog
            :tile="sized_tile"
            :place="sized_place"
            @size="set_size"
            @open-device="open_device"
            @close="sizing = null"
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

/* The rooms side by side where two or more fit, each with its own grid */
.devices-page__sections {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 420px), 1fr));
    align-items: start;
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

/* Moving tiles */
.devices-page--moving {
    user-select: none;
    cursor: grabbing;
}

/* The tile being moved, as big as on its grid, so it shows as much (DeviceTile's @container) */
.held-tile {
    position: fixed;
    z-index: 7000;
    container: tile / size;
    pointer-events: none;
    transform: scale(1.04);
    border-radius: 36px;
    box-shadow:
        0 8px 24px rgb(0 0 0 / 0.18),
        0 2px 6px rgb(0 0 0 / 0.12);
}

.held-tile > * {
    height: 100%;
}

@media (max-width: 599.98px) {
    .held-tile {
        border-radius: 28px;
    }
}

.rooms-hint {
    grid-column: 1 / -1;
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
