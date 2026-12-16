// The user's homes with their rooms, and the home on show
import axios from 'axios';

const by_name = (a, b) => a.name.localeCompare(b.name);

// Puts the item in the list in place of the one with its id, or adds it
const put = (list, item) => {
    const index = list.findIndex((existing) => existing.id === item.id);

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
        current_id: null,
    }),

    getters: {
        find: (state) => (id) => state.homes.find((home) => home.id === id) ?? null,

        // The home on show, the one the header switches from
        current: (state, getters) => getters.find(state.current_id),

        rooms_of: (state) => (home_id) => state.rooms.filter((room) => room.home_id === home_id),

        find_room: (state) => (id) => state.rooms.find((room) => room.id === id) ?? null,

        // How much a home holds, e.g. for "3 rooms · 12 devices · 1 offline"
        counts: (state, getters, root_state, root_getters) => (home_id) => {
            const devices = root_getters['devices/in_home'](home_id);

            return {
                rooms: getters.rooms_of(home_id).length,
                devices: devices.length,
                offline: devices.filter((device) => !device.is_online).length,
            };
        },
    },

    mutations: {
        // From /init. The home on show stays, unless the user has left it.
        set(state, { homes, rooms, current_home_id }) {
            state.homes = homes;
            state.rooms = rooms;

            if (!homes.some((home) => home.id === state.current_id)) {
                state.current_id = current_home_id;
            }
        },

        set_current(state, id) {
            state.current_id = id;
        },

        put_home(state, home) {
            put(state.homes, home);
        },

        put_room(state, room) {
            put(state.rooms, room);
        },

        remove_room(state, id) {
            state.rooms = state.rooms.filter((room) => room.id !== id);
        },
    },

    actions: {
        // Resolves to the new home. It takes in the user's boards that were in
        // no home, so everything is loaded again.
        async create({ dispatch }, name) {
            const { data } = await axios.post(route('homes.store'), { name });

            await dispatch('app/refresh', null, { root: true });

            return data.home;
        },

        async rename({ commit }, { id, name }) {
            const { data } = await axios.patch(route('homes.update', id), { name });

            commit('put_home', data.home);
        },

        // Creates the room, or changes it when room_id is given, with exactly
        // the given devices in it. Resolves to the room.
        async save_room({ commit }, { home_id, room_id = null, name, devices }) {
            const { data } = room_id
                ? await axios.patch(route('homes.rooms.update', [home_id, room_id]), { name, devices })
                : await axios.post(route('homes.rooms.store', home_id), { name, devices });

            commit('put_room', data.room);
            commit('devices/place_in_room', { home_id, room_id: data.room.id, uuids: devices }, { root: true });

            return data.room;
        },

        // Its devices stay in the home, without a room
        async delete_room({ commit }, room) {
            await axios.delete(route('homes.rooms.destroy', [room.home_id, room.id]));

            commit('remove_room', room.id);
            commit('devices/leave_room', room.id, { root: true });
        },
    },
};
