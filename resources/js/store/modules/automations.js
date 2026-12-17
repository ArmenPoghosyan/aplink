// The automations and the scenes of the user's homes, each with its board as
// it was left: blocks, wires, view and grid snap, and when its waiting blocks
// fire next. A scene is a board set only by hand (is_scene), shown on the
// dashboard among the devices: in a room or in none, at its position.
import axios from 'axios';

const by_name = (a, b) => a.name.localeCompare(b.name);

export default {
    namespaced: true,

    state: () => ({
        automations: [],
    }),

    getters: {
        find: (state) => (uuid) => state.automations.find((automation) => automation.uuid === uuid) ?? null,

        in_home: (state) => (home_uuid) =>
            state.automations.filter((automation) => automation.home_uuid === home_uuid && !automation.is_scene),

        scenes_in_home: (state) => (home_uuid) =>
            state.automations.filter((automation) => automation.home_uuid === home_uuid && automation.is_scene),

        // The devices a scene's Set State and Adjust blocks set, that are still in its home
        devices_of: (state, getters, root_state, root_getters) => (scene) =>
            [...new Set(scene.blocks.flatMap((block) => block.data.devices ?? []))]
                .map((uuid) => root_getters['devices/find'](uuid))
                .filter((device) => device?.home_uuid === scene.home_uuid),
    },

    mutations: {
        set_all(state, automations) {
            state.automations = automations;
        },

        // In place of the one with its uuid, or added
        put(state, automation) {
            const index = state.automations.findIndex((existing) => existing.uuid === automation.uuid);

            if (index === -1) {
                state.automations.push(automation);
            } else {
                state.automations[index] = automation;
            }

            state.automations.sort(by_name);
        },

        // { uuid, timers: { <block id>: <ISO time> } }, as its board at work is told
        set_timers(state, { uuid, timers }) {
            const automation = state.automations.find((existing) => existing.uuid === uuid);

            if (automation) {
                automation.timers = timers;
            }
        },

        remove(state, uuid) {
            state.automations = state.automations.filter((automation) => automation.uuid !== uuid);
        },

        // { uuid: position }, for the scenes dragged to new places
        set_positions(state, positions) {
            for (const automation of state.automations) {
                if (automation.uuid in positions) {
                    automation.position = positions[automation.uuid];
                }
            }
        },

        // The given scenes move into the room, the home's others leave it
        place_in_room(state, { home_uuid, room_uuid, uuids }) {
            for (const automation of state.automations) {
                if (uuids.includes(automation.uuid)) {
                    automation.room_uuid = room_uuid;
                } else if (automation.home_uuid === home_uuid && automation.room_uuid === room_uuid) {
                    automation.room_uuid = null;
                }
            }
        },

        leave_room(state, room_uuid) {
            for (const automation of state.automations) {
                if (automation.room_uuid === room_uuid) {
                    automation.room_uuid = null;
                }
            }
        },
    },

    actions: {
        // Resolves to the new automation, with an empty board, or the new scene, with a Start block
        async create({ commit }, { home_uuid, name, is_scene = false }) {
            const { data } = await axios.post(route('homes.automations.store', home_uuid), { name, is_scene });

            commit('put', data.automation);

            return data.automation;
        },

        // Any of name, is_enabled, blocks, wires, viewport and snap, and a scene's room_uuid
        async update({ commit }, { uuid, changes }) {
            const { data } = await axios.patch(route('automations.update', uuid), changes);

            commit('put', data.automation);
        },

        // Runs it by hand, or sets the scene, as the devices are now: its Start blocks fire too
        async run(_, uuid) {
            await axios.post(route('automations.run', uuid));
        },

        async remove({ commit }, uuid) {
            await axios.delete(route('automations.destroy', uuid));

            commit('remove', uuid);
        },
    },
};
