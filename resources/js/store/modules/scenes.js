// The scenes of the user's homes: saved sets of states, each kept as
// { <device uuid>: { on_off: true, brightness: 40 } }. Setting one goes
// through the devices module, so the devices change on screen at once.
import axios from 'axios';

const by_name = (a, b) => a.name.localeCompare(b.name);

export default {
    namespaced: true,

    state: () => ({
        scenes: [],
    }),

    getters: {
        find: (state) => (uuid) => state.scenes.find((scene) => scene.uuid === uuid) ?? null,

        in_home: (state) => (home_uuid) => state.scenes.filter((scene) => scene.home_uuid === home_uuid),
    },

    mutations: {
        set_all(state, scenes) {
            state.scenes = scenes;
        },

        // In place of the one with its uuid, or added
        put(state, scene) {
            const index = state.scenes.findIndex((existing) => existing.uuid === scene.uuid);

            if (index === -1) {
                state.scenes.push(scene);
            } else {
                state.scenes[index] = scene;
            }

            state.scenes.sort(by_name);
        },

        remove(state, uuid) {
            state.scenes = state.scenes.filter((scene) => scene.uuid !== uuid);
        },
    },

    actions: {
        // Resolves to the new scene
        async create({ commit }, { home_uuid, name, states }) {
            const { data } = await axios.post(route('homes.scenes.store', home_uuid), { name, states });

            commit('put', data.scene);

            return data.scene;
        },

        // Any of name and states
        async update({ commit }, { uuid, changes }) {
            const { data } = await axios.patch(route('scenes.update', uuid), changes);

            commit('put', data.scene);
        },

        async remove({ commit }, uuid) {
            await axios.delete(route('scenes.destroy', uuid));

            commit('remove', uuid);
        },
    },
};
