// The automations of the user's homes, each with its board as it was left:
// blocks, wires, view and grid snap, and when its waiting blocks fire next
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

        // Runs it by hand, as the devices are now: its Start blocks fire too
        async run(_, uuid) {
            await axios.post(route('automations.run', uuid));
        },

        async remove({ commit }, uuid) {
            await axios.delete(route('automations.destroy', uuid));

            commit('remove', uuid);
        },
    },
};
