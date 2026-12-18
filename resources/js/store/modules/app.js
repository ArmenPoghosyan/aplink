// The signed-in user, and loading the other stores. One request (/init) fills
// them all when the app starts. After that the server pushes what changes
// elsewhere (store/live.js): states set from Google Assistant, boards going
// offline, a room someone added. Nothing is asked for while the app is idle.
import axios from 'axios';
import { Notify } from 'quasar';
import { connect, follow } from '@/store/live';

const RETRY_AFTER_MS = 5000;

// Only the newest refresh fills the stores, should the answers come back out of order
let latest_refresh = 0;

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
        async load({ state, commit, dispatch }, user_uuid) {
            if (state.loaded && state.user?.uuid === user_uuid) {
                return;
            }

            commit('set_loaded', false);

            try {
                await dispatch('refresh');
            } catch (error) {
                if (error.response?.status === 401) {
                    return;
                }

                Notify.create({ type: 'negative', message: "Couldn't load your homes. Trying again…" });
                setTimeout(() => dispatch('load', user_uuid), RETRY_AFTER_MS);
            }
        },

        // Fills every store with what the server has now, and listens for what
        // changes in it
        async refresh({ commit, dispatch }) {
            const refresh = ++latest_refresh;
            const { data } = await axios.get(route('init'));

            if (refresh !== latest_refresh) {
                return;
            }

            commit('set_user', data.user);
            commit('catalog/set', data, { root: true });
            commit('homes/set', data, { root: true });
            commit('devices/set_all', data.devices, { root: true });
            commit('boards/set_all', data.boards, { root: true });
            commit('automations/set_all', data.automations, { root: true });
            commit('groups/set_all', data.groups, { root: true });
            commit('set_loaded', true);

            dispatch('listen', data);
        },

        // After a push about a change, or a reconnection that may have missed
        // some. Once the user is logged out, nothing is listened to anymore.
        async refresh_after_push({ commit, dispatch }) {
            try {
                await dispatch('refresh');
            } catch (error) {
                if (error.response?.status === 401) {
                    follow([], {});
                    commit('set_loaded', false);
                }
            }
        },

        // The user's channel, and each home's
        listen({ commit, dispatch }, { user, homes, broadcasting }) {
            // The server broadcasts nothing
            if (!broadcasting) {
                return;
            }

            connect(broadcasting, () => dispatch('refresh_after_push'));

            follow([`users.${user.uuid}`, ...homes.map((home) => `homes.${home.uuid}`)], {
                'device.state': (push) => commit('devices/merge_state', push, { root: true }),
                'board.status': (push) => {
                    commit('devices/set_board_status', push, { root: true });
                    commit('boards/set_status', push, { root: true });
                },
                'data.changed': () => dispatch('refresh_after_push'),
                // A scene's run: whether its Sleeps and Loops are at work
                'automation.ran': (push) => commit('automations/set_timers', push, { root: true }),
            });
        },
    },
};
