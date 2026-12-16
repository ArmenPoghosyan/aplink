// The signed-in user, and loading the other stores. One request (/init) fills
// them all when the app starts, and again every few seconds so that what
// changed elsewhere shows up: states set from Google Assistant, boards going
// offline, a home someone shared.
import axios from 'axios';
import { Notify } from 'quasar';

const REFRESH_EVERY_MS = 10000;

let refresh_timer = null;

export default {
    namespaced: true,

    state: () => ({
        loaded: false,
        user: null,
    }),

    mutations: {
        set_loaded(state, loaded) {
            state.loaded = loaded;
        },

        set_user(state, user) {
            state.user = user;
        },
    },

    actions: {
        // Every page of the app asks for it. It loads once per user: after
        // logging in as someone else, the stores fill again.
        async load({ state, commit, dispatch }, user_id) {
            if (!refresh_timer) {
                refresh_timer = setInterval(() => dispatch('refresh_in_background'), REFRESH_EVERY_MS);
            }

            if (state.loaded && state.user?.id === user_id) {
                return;
            }

            commit('set_loaded', false);

            try {
                await dispatch('refresh');
            } catch {
                // The next refresh in the background tries again
                Notify.create({ type: 'negative', message: "Couldn't load your homes. Trying again…" });
            }
        },

        // Fills every store with what the server has now
        async refresh({ commit }) {
            const { data } = await axios.get(route('init'));

            commit('set_user', data.user);
            commit('catalog/set', data, { root: true });
            commit('homes/set', data, { root: true });
            commit('devices/set_all', data.devices, { root: true });
            commit('boards/set_all', data.boards, { root: true });
            commit('set_loaded', true);
        },

        // Skipped while the tab is hidden, and stopped once the user is logged out
        async refresh_in_background({ dispatch }) {
            if (document.hidden) {
                return;
            }

            try {
                await dispatch('refresh');
            } catch (error) {
                if (error.response?.status === 401) {
                    clearInterval(refresh_timer);
                    refresh_timer = null;
                }
            }
        },
    },
};
