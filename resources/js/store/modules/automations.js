// The automations of the user's homes, each with its board as it was left:
// blocks, wires, view and grid snap
import axios from 'axios';

const by_name = (a, b) => a.name.localeCompare(b.name);

export default {
    namespaced: true,

    state: () => ({
        automations: [],
    }),

    getters: {
        find: (state) => (uuid) => state.automations.find((automation) => automation.uuid === uuid) ?? null,

        in_home: (state) => (home_uuid) => state.automations.filter((automation) => automation.home_uuid === home_uuid),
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

        remove(state, uuid) {
            state.automations = state.automations.filter((automation) => automation.uuid !== uuid);
        },
    },

    actions: {
        // Resolves to the new automation, with an empty board
        async create({ commit }, { home_uuid, name }) {
            const { data } = await axios.post(route('homes.automations.store', home_uuid), { name });

            commit('put', data.automation);

            return data.automation;
        },

        // Any of name, is_enabled, blocks, wires, viewport and snap
        async update({ commit }, { uuid, changes }) {
            const { data } = await axios.patch(route('automations.update', uuid), changes);

            commit('put', data.automation);
        },

        async remove({ commit }, uuid) {
            await axios.delete(route('automations.destroy', uuid));

            commit('remove', uuid);
        },
    },
};
