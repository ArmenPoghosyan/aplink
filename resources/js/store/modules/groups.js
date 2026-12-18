// The dashboard's groups: named tiles that hold devices and scenes of one room.
// A group doesn't list what's in it: each device and scene has its group_uuid.
import axios from 'axios';

// Where they were dragged to, then by name
const by_position = (a, b) => (a.position ?? Infinity) - (b.position ?? Infinity) || a.name.localeCompare(b.name);

// The given devices and scenes are in the group and its room, the others leave it
const place = (commit, group, uuids) => {
    const placed = { group_uuid: group.uuid, room_uuid: group.room_uuid, uuids };

    commit('devices/place_in_group', placed, { root: true });
    commit('automations/place_in_group', placed, { root: true });
};

export default {
    namespaced: true,

    state: () => ({
        groups: [],
    }),

    getters: {
        find: (state) => (uuid) => state.groups.find((group) => group.uuid === uuid) ?? null,

        in_home: (state) => (home_uuid) => state.groups.filter((group) => group.home_uuid === home_uuid),

        // Its devices and scenes, in their order inside it
        items_of: (state, getters, root_state) => (uuid) =>
            [
                ...root_state.devices.devices.filter((device) => device.group_uuid === uuid),
                ...root_state.automations.automations.filter((scene) => scene.group_uuid === uuid),
            ].sort(by_position),
    },

    mutations: {
        // From /init
        set_all(state, groups) {
            state.groups = groups;
        },

        put(state, group) {
            const index = state.groups.findIndex((existing) => existing.uuid === group.uuid);

            if (index === -1) {
                state.groups.push(group);
            } else {
                state.groups[index] = group;
            }
        },

        remove(state, uuid) {
            state.groups = state.groups.filter((group) => group.uuid !== uuid);
        },

        // { uuid: place }, for the groups moved or resized on the dashboard (lib/tile_layout.js)
        set_places(state, places) {
            for (const group of state.groups) {
                if (group.uuid in places) {
                    group.place = places[group.uuid];
                }
            }
        },

        // Its room was deleted: it's in none, and so is what's in it
        leave_room(state, room_uuid) {
            for (const group of state.groups) {
                if (group.room_uuid === room_uuid) {
                    group.room_uuid = null;
                }
            }
        },
    },

    actions: {
        // A group of the given devices and scenes, which move into its room.
        // Resolves to the group.
        async create({ commit }, { home_uuid, room_uuid, name, items }) {
            const { data } = await axios.post(route('homes.groups.store', home_uuid), { name, room_uuid, items });

            commit('put', data.group);
            place(commit, data.group, items);

            return data.group;
        },

        // Any of name, room_uuid and items, which are then exactly what's in it.
        // What's in it moves to its room.
        async update({ commit, getters }, { uuid, changes }) {
            const group = getters.find(uuid);
            const { data } = await axios.patch(route('homes.groups.update', [group.home_uuid, uuid]), changes);

            commit('put', data.group);
            place(commit, data.group, changes.items ?? getters.items_of(uuid).map((item) => item.uuid));
        },

        // What was in it stays in its room, among the others
        async remove({ commit }, group) {
            await axios.delete(route('homes.groups.destroy', [group.home_uuid, group.uuid]));

            commit('remove', group.uuid);
            commit('devices/leave_group', group.uuid, { root: true });
            commit('automations/leave_group', group.uuid, { root: true });
        },
    },
};
