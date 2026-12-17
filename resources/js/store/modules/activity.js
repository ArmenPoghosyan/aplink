// Each home's activity, as far as it has been looked at: the changes of its
// devices' states, newest first, with who made them. It's fetched a page at a
// time once the activity page is opened, not by /init.
import axios from 'axios';

export default {
    namespaced: true,

    state: () => ({
        // { <home uuid>: { changes: [...], cursor: <the next page's> or null at the end } }
        homes: {},
    }),

    getters: {
        of: (state) => (uuid) => state.homes[uuid] ?? null,
    },

    mutations: {
        set(state, { uuid, changes, cursor }) {
            state.homes[uuid] = { changes, cursor };
        },

        add_page(state, { uuid, changes, cursor }) {
            state.homes[uuid].changes.push(...changes);
            state.homes[uuid].cursor = cursor;
        },
    },

    actions: {
        // The newest changes, in place of the ones fetched before
        async fetch({ commit }, uuid) {
            const { data } = await axios.get(route('homes.activity', uuid));

            commit('set', { uuid, changes: data.changes, cursor: data.cursor });
        },

        // The older changes that come after those fetched
        async fetch_more({ state, commit }, uuid) {
            const cursor = state.homes[uuid]?.cursor;

            if (!cursor) {
                return;
            }

            const { data } = await axios.get(route('homes.activity', { home: uuid, cursor }));

            commit('add_page', { uuid, changes: data.changes, cursor: data.cursor });
        },
    },
};
