// The charts of the devices' readings, as far as they have been looked at: a
// temperature's average over each stretch of the last day or week. A chart is
// fetched once its device is opened, not by /init.
import axios from 'axios';

const key = (uuid, field, range) => `${uuid}/${field}/${range}`;

export default {
    namespaced: true,

    state: () => ({
        // { "<device uuid>/<field>/<range>": { from, to, step, points: [{ at, value }], low, high, fetched_at } }
        charts: {},
    }),

    getters: {
        chart: (state) => (uuid, field, range) => state.charts[key(uuid, field, range)] ?? null,
    },

    mutations: {
        set(state, { uuid, field, range, chart }) {
            state.charts[key(uuid, field, range)] = chart;
        },
    },

    actions: {
        // range is day or week
        async fetch({ commit }, { uuid, field, range }) {
            const { data } = await axios.get(route('devices.readings', { device: uuid, field, range }));

            commit('set', {
                uuid,
                field,
                range,
                chart: {
                    from: data.from,
                    to: data.to,
                    step: data.step,
                    points: data.points,
                    low: data.low,
                    high: data.high,
                    fetched_at: Date.now(),
                },
            });
        },
    },
};
