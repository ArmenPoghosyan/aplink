// The user's homes with their rooms, and the home on show
import axios from 'axios';
import { Notify } from 'quasar';
import { layout_tiles } from '@/lib/tile_layout';

const by_name = (a, b) => a.name.localeCompare(b.name);

// Puts the item in the list in place of the one with its uuid, or adds it
const put = (list, item) => {
    const index = list.findIndex((existing) => existing.uuid === item.uuid);

    if (index === -1) {
        list.push(item);
    } else {
        list[index] = item;
    }

    list.sort(by_name);
};

export default {
    namespaced: true,

    state: () => ({
        homes: [],
        rooms: [],
        current_uuid: null,
    }),

    getters: {
        find: (state) => (uuid) => state.homes.find((home) => home.uuid === uuid) ?? null,

        // The home on show, the one the header switches from
        current: (state, getters) => getters.find(state.current_uuid),

        rooms_of: (state) => (home_uuid) => state.rooms.filter((room) => room.home_uuid === home_uuid),

        find_room: (state) => (uuid) => state.rooms.find((room) => room.uuid === uuid) ?? null,

        // How much a home holds, e.g. for "3 rooms · 12 devices · 1 offline"
        counts: (state, getters, root_state, root_getters) => (home_uuid) => {
            const devices = root_getters['devices/in_home'](home_uuid);

            return {
                rooms: getters.rooms_of(home_uuid).length,
                devices: devices.length,
                offline: devices.filter((device) => !device.is_online).length,
            };
        },
    },

    mutations: {
        // From /init. The home on show stays, unless the user has left it.
        set(state, { homes, rooms, current_home_uuid }) {
            state.homes = homes;
            state.rooms = rooms;

            if (!homes.some((home) => home.uuid === state.current_uuid)) {
                state.current_uuid = current_home_uuid;
            }
        },

        set_current(state, uuid) {
            state.current_uuid = uuid;
        },

        put_home(state, home) {
            put(state.homes, home);
        },

        put_room(state, room) {
            put(state.rooms, room);
        },

        remove_room(state, uuid) {
            state.rooms = state.rooms.filter((room) => room.uuid !== uuid);
        },
    },

    actions: {
        // Resolves to the new home. It takes in the user's boards that were in
        // no home, so everything is loaded again.
        async create({ dispatch }, name) {
            // The automations' times of day go by it: this device's, until it's changed
            const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            const { data } = await axios.post(route('homes.store'), { name, timezone });

            await dispatch('app/refresh', null, { root: true });

            return data.home;
        },

        async rename({ commit }, { uuid, name }) {
            const { data } = await axios.patch(route('homes.update', uuid), { name });

            commit('put_home', data.home);
        },

        // Any of timezone, latitude and longitude (both or neither)
        async update({ commit }, { uuid, changes }) {
            const { data } = await axios.patch(route('homes.update', uuid), changes);

            commit('put_home', data.home);
        },

        // Creates the room, or changes it when room_uuid is given, with exactly
        // the given devices and scenes in it. Resolves to the room.
        async save_room({ commit }, { home_uuid, room_uuid = null, name, devices, scenes }) {
            const { data } = room_uuid
                ? await axios.patch(route('homes.rooms.update', [home_uuid, room_uuid]), { name, devices, scenes })
                : await axios.post(route('homes.rooms.store', home_uuid), { name, devices, scenes });

            const placed = { home_uuid, room_uuid: data.room.uuid };

            commit('put_room', data.room);
            commit('devices/place_in_room', { ...placed, uuids: devices }, { root: true });
            commit('automations/place_in_room', { ...placed, uuids: scenes }, { root: true });

            return data.room;
        },

        // Its devices and scenes stay in the home, without a room
        async delete_room({ commit }, room) {
            await axios.delete(route('homes.rooms.destroy', [room.home_uuid, room.uuid]));

            commit('remove_room', room.uuid);
            commit('devices/leave_room', room.uuid, { root: true });
            commit('automations/leave_room', room.uuid, { root: true });
            commit('groups/leave_room', room.uuid, { root: true });
        },

        // The places of a grid's tiles, as the dashboard shows them now: a room's
        // devices, scenes and groups, or what's in a group. `grid` is the room's or
        // group's uuid, null for what's in no room, and `layout` { uuid: { x, y, w, h } }
        // (lib/tile_layout.js). Saved for everyone in the home.
        async layout({ commit }, { home_uuid, grid, layout }) {
            const places = Object.fromEntries(Object.entries(layout).map(([uuid, place]) => [uuid, { grid, ...place }]));

            commit('devices/set_places', places, { root: true });
            commit('automations/set_places', places, { root: true });
            commit('groups/set_places', places, { root: true });

            try {
                await axios.patch(route('homes.layout', home_uuid), { tiles: layout_tiles(layout, grid) });
            } catch {
                Notify.create({ type: 'negative', message: "Couldn't save where the tiles are." });
            }
        },
    },
};
