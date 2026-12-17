// Each automation's run history, as far as it has been looked at: what set each
// run off and what it did, the latest first. It's fetched a page at a time once
// the history is opened on the automation's board, not by /init.
import axios from 'axios';

export default {
    namespaced: true,

    state: () => ({
        // { <automation uuid>: { runs: [...], cursor: <the next page's> or null at the end } }
        automations: {},
    }),

    getters: {
        of: (state) => (uuid) => state.automations[uuid] ?? null,
    },

    mutations: {
        set(state, { uuid, runs, cursor }) {
            state.automations[uuid] = { runs, cursor };
        },

        add_page(state, { uuid, runs, cursor }) {
            state.automations[uuid].runs.push(...runs);
            state.automations[uuid].cursor = cursor;
        },
    },

    actions: {
        // The latest runs, in place of the ones fetched before
        async fetch({ commit }, uuid) {
            const { data } = await axios.get(route('automations.runs', uuid));

            commit('set', { uuid, runs: data.runs, cursor: data.cursor });
        },

        // The earlier runs that come after those fetched
        async fetch_more({ state, commit }, uuid) {
            const cursor = state.automations[uuid]?.cursor;

            if (!cursor) {
                return;
            }

            const { data } = await axios.get(route('automations.runs', { automation: uuid, cursor }));

            commit('add_page', { uuid, runs: data.runs, cursor: data.cursor });
        },
    },
};
