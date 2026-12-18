// The user's own boards. Their devices are in the devices store.
import { create } from 'zustand';
import { api } from '@/api';

export const use_boards = create((set, get) => ({
    boards: [],

    // From /init
    set_all(boards) {
        set({ boards });
    },

    // Pushed by the server: the board came online or went offline
    set_status({ uuid, is_online, last_active }) {
        set({
            boards: get().boards.map((board) => (board.uuid === uuid ? { ...board, is_online, last_active } : board)),
        });
    },

    // ping, status or restart. The server waits for the board's answer, a few
    // seconds at most, and this resolves to what it said; throws on failure.
    async command(uuid, command) {
        const { data } = await api.post(`boards/${uuid}/${command}`);

        return data;
    },
}));
