// Each device's history, as far as it has been looked at: what changed, when
// and who changed it, newest first. It's fetched a page at a time once the
// device's history is opened, not by /init.
import axios from 'axios';

export default {
    namespaced: true,

    state: () => ({
        // { <device uuid>: { changes: [...], cursor: <the next page's> or null at the end } }
        devices: {},
    }),

    getters: {
        of: (state) => (uuid) => state.devices[uuid] ?? null,
    },

    mutations: {
        set(state, { uuid, changes, cursor }) {
            state.devices[uuid] = { changes, cursor };
        },

        add_page(state, { uuid, changes, cursor }) {
            state.devices[uuid].changes.push(...changes);
            state.devices[uuid].cursor = cursor;
        },
    },

    actions: {
        // The newest changes, in place of the ones fetched before
        async fetch({ commit }, uuid) {
            const { data } = await axios.get(route('devices.history', uuid));

            commit('set', { uuid, changes: data.changes, cursor: data.cursor });
        },

        // The older changes that come after those fetched
        async fetch_more({ state, commit }, uuid) {
            const cursor = state.devices[uuid]?.cursor;

            if (!cursor) {
                return;
            }

            const { data } = await axios.get(route('devices.history', { device: uuid, cursor }));

            commit('add_page', { uuid, changes: data.changes, cursor: data.cursor });
        },
    },
};
