// Each automation's run history, as far as it has been looked at: what set each
// run off and what it did, the latest first. It's fetched a page at a time
// once its runs are opened, not by /init (the website's store/modules/runs.js).
import { create } from 'zustand';
import { api } from '@/api';

// Only the newest fetch of an automation fills it, should the answers come back out of order
const latest_fetch = new Map();

export const use_runs = create((set, get) => ({
    // { <automation uuid>: { runs: [...], cursor: <the next page's> or null at the end } }
    automations: {},

    // The latest runs, in place of the ones fetched before. Throws on failure.
    async fetch(uuid) {
        const fetch = (latest_fetch.get(uuid) ?? 0) + 1;
        latest_fetch.set(uuid, fetch);

        const { data } = await api.get(`automations/${uuid}/runs`);

        if (latest_fetch.get(uuid) === fetch) {
            set({ automations: { ...get().automations, [uuid]: { runs: data.runs, cursor: data.cursor } } });
        }
    },

    // The earlier runs that come after those fetched. Throws on failure.
    async fetch_more(uuid) {
        const cursor = get().automations[uuid]?.cursor;

        if (!cursor) {
            return;
        }

        const { data } = await api.get(`automations/${uuid}/runs`, { params: { cursor } });
        const history = get().automations[uuid];

        // The list was fetched anew meanwhile, or this page was added already
        if (history?.cursor !== cursor) {
            return;
        }

        set({
            automations: {
                ...get().automations,
                [uuid]: { runs: [...history.runs, ...data.runs], cursor: data.cursor },
            },
        });
    },
}));

// An automation's runs as far as they're fetched: null until they are
export const use_runs_of = (uuid) => use_runs((state) => state.automations[uuid] ?? null);
