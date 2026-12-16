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
