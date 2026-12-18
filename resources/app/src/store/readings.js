// The charts of the devices' readings, as far as they have been looked at: a
// temperature's average over each stretch of the last day or week. A chart is
// fetched once its device is opened, not by /init.
import { create } from 'zustand';
import { api } from '@/api';

const key = (uuid, field, range) => `${uuid}/${field}/${range}`;

export const use_readings = create((set, get) => ({
    // { "<device uuid>/<field>/<range>": { from, to, step, points: [{ at, value }], low, high, fetched_at } }
    charts: {},

    find(uuid, field, range) {
        return get().charts[key(uuid, field, range)] ?? null;
    },

    // range is day or week. Throws on failure.
    async fetch({ uuid, field, range }) {
        const { data } = await api.get(`devices/${uuid}/readings`, { params: { field, range } });

        const chart = {
            from: data.from,
            to: data.to,
            step: data.step,
            points: data.points,
            low: data.low,
            high: data.high,
            fetched_at: Date.now(),
        };

        set({ charts: { ...get().charts, [key(uuid, field, range)]: chart } });
    },
}));

// One chart, kept up to date: null until it's fetched
export const use_chart = (uuid, field, range) => use_readings((state) => state.charts[key(uuid, field, range)] ?? null);
