// Each home's activity, as far as it has been looked at: the changes of its
// devices' states, newest first, with who made them. It's fetched a page at a
// time once the Activity tab is shown, not by /init (the website's
// store/modules/activity.js).
import { create } from 'zustand';
import { api } from '@/api';

// Only the newest fetch of a home fills it, should the answers come back out of order
const latest_fetch = new Map();

export const use_activity = create((set, get) => ({
    // { <home uuid>: { changes: [...], cursor: <the next page's> or null at the end } }
    homes: {},

    // The newest changes, in place of the ones fetched before. Throws on failure.
    async fetch(home_uuid) {
        const fetch = (latest_fetch.get(home_uuid) ?? 0) + 1;
        latest_fetch.set(home_uuid, fetch);

        const { data } = await api.get(`homes/${home_uuid}/activity`);

        if (latest_fetch.get(home_uuid) === fetch) {
            set({ homes: { ...get().homes, [home_uuid]: { changes: data.changes, cursor: data.cursor } } });
        }
    },

    // The older changes that come after those fetched. Throws on failure.
    async fetch_more(home_uuid) {
        const cursor = get().homes[home_uuid]?.cursor;

        if (!cursor) {
            return;
        }

        const { data } = await api.get(`homes/${home_uuid}/activity`, { params: { cursor } });
        const activity = get().homes[home_uuid];

        // The list was fetched anew meanwhile, or this page was added already
        if (activity?.cursor !== cursor) {
            return;
        }

        set({
            homes: {
                ...get().homes,
                [home_uuid]: { changes: [...activity.changes, ...data.changes], cursor: data.cursor },
            },
        });
    },
}));

// A home's activity as far as it's fetched: null until it is
export const use_activity_of = (home_uuid) => use_activity((state) => state.homes[home_uuid] ?? null);
