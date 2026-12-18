// The user's homes with their rooms, and the home on show
import { useMemo } from 'react';
import { create } from 'zustand';
import { api } from '@/api';
import { layout_tiles } from '@/lib/tile_layout';
import { notify } from '@/store/notices';
import { use_automations } from '@/store/automations';
import { use_devices } from '@/store/devices';
import { use_groups } from '@/store/groups';

const by_name = (a, b) => a.name.localeCompare(b.name);

// The list with the item in place of the one with its uuid, or added, by name
const put = (list, item) => [...list.filter((existing) => existing.uuid !== item.uuid), item].sort(by_name);

export const use_homes = create((set, get) => ({
    homes: [],
    rooms: [],
    current_uuid: null,

    find(uuid) {
        return get().homes.find((home) => home.uuid === uuid) ?? null;
    },

    // From /init. The home on show stays, unless the user has left it.
    set({ homes, rooms, current_home_uuid }) {
        const current_uuid = homes.some((home) => home.uuid === get().current_uuid) ? get().current_uuid : current_home_uuid;

        set({ homes, rooms, current_uuid });
    },

    set_current(uuid) {
        set({ current_uuid: uuid });
    },

    put_home(home) {
        set({ homes: put(get().homes, home) });
    },

    // Any of name, timezone, latitude and longitude (both or neither). Throws on failure.
    async update(uuid, changes) {
        const { data } = await api.patch(`homes/${uuid}`, changes);

        get().put_home(data.home);
    },

    // Creates the room, or changes it when room_uuid is given, with exactly the
    // given devices and scenes in it. Resolves to the room; throws on failure.
    async save_room({ home_uuid, room_uuid = null, name, devices, scenes }) {
        const fields = { name, devices, scenes };
        const { data } = room_uuid
            ? await api.patch(`homes/${home_uuid}/rooms/${room_uuid}`, fields)
            : await api.post(`homes/${home_uuid}/rooms`, fields);

        const placed = { home_uuid, room_uuid: data.room.uuid };

        set({ rooms: put(get().rooms, data.room) });
        use_devices.getState().place_in_room({ ...placed, uuids: devices });
        use_automations.getState().place_in_room({ ...placed, uuids: scenes });

        return data.room;
    },

    // Its devices, scenes and groups stay in the home, without a room
    async delete_room(room) {
        await api.delete(`homes/${room.home_uuid}/rooms/${room.uuid}`);

        set({ rooms: get().rooms.filter((each) => each.uuid !== room.uuid) });
        use_devices.getState().leave_room(room.uuid);
        use_automations.getState().leave_room(room.uuid);
        use_groups.getState().leave_room(room.uuid);
    },

    // The places of a grid's tiles, as the dashboard shows them now: a room's
    // devices, scenes and groups, or what's in a group. `grid` is the room's or
    // group's uuid, null for what's in no room, and `layout` { uuid: { x, y, w, h } }
    // (lib/tile_layout.js). Saved for everyone in the home.
    async layout(home_uuid, grid, layout) {
        const places = Object.fromEntries(Object.entries(layout).map(([uuid, place]) => [uuid, { grid, ...place }]));

        use_devices.getState().set_places(places);
        use_automations.getState().set_places(places);
        use_groups.getState().set_places(places);

        try {
            await api.patch(`homes/${home_uuid}/layout`, { tiles: layout_tiles(layout, grid) });
        } catch {
            notify("Couldn't save where the tiles are.", 'negative');
        }
    },
}));

// The home on show, kept up to date
export const use_current_home = () =>
    use_homes((state) => state.homes.find((home) => home.uuid === state.current_uuid) ?? null);

// A home's rooms, by name
export function use_rooms_of(home_uuid) {
    const rooms = use_homes((state) => state.rooms);

    return useMemo(() => rooms.filter((room) => room.home_uuid === home_uuid), [rooms, home_uuid]);
}
