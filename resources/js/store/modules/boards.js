// The user's own boards. Their devices are in the devices store.
import axios from 'axios';

export default {
    namespaced: true,

    state: () => ({
        boards: [],
    }),

    mutations: {
        set_all(state, boards) {
            state.boards = boards;
        },

        // Pushed by the server: the board came online or went offline
        set_status(state, { uuid, is_online, last_active }) {
            const board = state.boards.find((existing) => existing.uuid === uuid);

            if (board) {
                board.is_online = is_online;
                board.last_active = last_active;
            }
        },
    },

    actions: {
        // ping, status or restart. The server waits for the board's answer, a
        // few seconds at most, and this resolves to what it said.
        async command(context, { uuid, command }) {
            const { data } = await axios.post(route(`boards.${command}`, uuid));

            return data;
        },
    },
};
