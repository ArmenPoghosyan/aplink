// Each device's history, as far as it has been looked at: what changed, when
// and who changed it, newest first. It's fetched a page at a time once the
// device's history is opened, not by /init.
import { create } from 'zustand';
import { api } from '@/api';

export const use_history = create((set, get) => ({
    // { <device uuid>: { changes: [...], cursor: <the next page's> or null at the end } }
    devices: {},

    // The newest changes, in place of the ones fetched before. Throws on failure.
    async fetch(uuid) {
        const { data } = await api.get(`devices/${uuid}/history`);

        set({ devices: { ...get().devices, [uuid]: { changes: data.changes, cursor: data.cursor } } });
    },

    // The older changes that come after those fetched. Throws on failure.
    async fetch_more(uuid) {
        const cursor = get().devices[uuid]?.cursor;

        if (!cursor) {
            return;
        }

        const { data } = await api.get(`devices/${uuid}/history`, { params: { cursor } });
        const changes = [...get().devices[uuid].changes, ...data.changes];

        set({ devices: { ...get().devices, [uuid]: { changes, cursor: data.cursor } } });
    },
}));

// One device's history, kept up to date: null until it's fetched
export const use_history_of = (uuid) => use_history((state) => state.devices[uuid] ?? null);
