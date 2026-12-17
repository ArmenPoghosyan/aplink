<script setup>
// A reading's chart, like a temperature over the last 24 hours or 7 days: a
// line through its averages, with the latest one written at its end. Pointing
// at the chart, or the arrow keys once it's focused, reads any point; the
// table view lists them all.
import { computed, ref, watch } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import SegmentedButtons from '@/Components/Automations/SegmentedButtons.vue';

const props = defineProps({
    device: {
        type: Object,
        required: true,
    },
    // The reading's ability: { field, control: { label, unit } }
    reading: {
        type: Object,
        required: true,
    },
});

const $q = useQuasar();
const store = useStore();

const RANGES = [
    { value: 'day', label: '24 hours' },
    { value: 'week', label: '7 days' },
];

const range = ref('day');
const as_table = ref(false);
const loading = ref(false);

const chart = computed(() => store.getters['readings/chart'](props.device.uuid, props.reading.field, range.value));

const load = async () => {
    loading.value = true;

    try {
        await store.dispatch('readings/fetch', { uuid: props.device.uuid, field: props.reading.field, range: range.value });
    } catch {
        $q.notify({ type: 'negative', message: "Couldn't load the chart." });
    } finally {
        loading.value = false;
    }
};

// A new reading comes every few seconds: the chart catches up at most once a minute
const REFRESH_MS = 60_000;

const is_stale = () => Date.now() - (chart.value?.fetched_at ?? 0) > REFRESH_MS;

watch([() => props.reading.field, range], () => is_stale() && load(), { immediate: true });

watch(
    () => props.device.state[props.reading.field],
    () => !loading.value && is_stale() && load(),
);

// Words for values and times
const unit = computed(() => props.reading.control.unit ?? '');
const value_text = (value) => `${value}${unit.value}`;

const time_format = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' });
const weekday_format = new Intl.DateTimeFormat('en-GB', { weekday: 'short' });

// The stretch a point averages, e.g. "Wed 14:30–14:40"
const stretch_text = (point) =>
    `${weekday_format.format(point.start)} ${time_format.format(point.start)}–${time_format.format(point.end)}`;

// Each point sits in the middle of the stretch it averages
const points = computed(() => {
    const step_ms = (chart.value?.step ?? 0) * 1000;

    return (chart.value?.points ?? []).map(({ at, value }) => {
        const start = Date.parse(at);

        return { start, end: start + step_ms, time: start + step_ms / 2, value };
    });
});

// The line breaks where the device didn't report
const segments = computed(() => {
    const gap_ms = (chart.value?.step ?? 0) * 1000 * 1.5;

    return points.value.reduce((result, point, index) => {
        const previous = points.value[index - 1];

        if (!previous || point.time - previous.time > gap_ms) {
            result.push([]);
        }

        result.at(-1).push(point);

        return result;
    }, []);
});

// Geometry, in pixels. The height takes in the times under the plot.
const HEIGHT = 200;
const TIMES_BAND = 24;
const TOP = 28;
const LEFT = 40;
const RIGHT = 12;

const width = ref(0);

const plot = computed(() => ({ left: LEFT, right: width.value - RIGHT, top: TOP, bottom: HEIGHT - TIMES_BAND }));

// Round values about four steps apart, around the lowest and highest point
const value_ticks = computed(() => {
    const values = points.value.map((point) => point.value);

    if (!values.length) {
        return [0, 1];
    }

    let low = Math.min(...values);
    let high = Math.max(...values);

    if (low === high) {
        low -= 1;
        high += 1;
    }

    const rough = Math.max((high - low) / 4, 0.25);
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = [1, 2, 5, 10].map((times) => times * power).find((candidate) => candidate >= rough);
    const ticks = [];

    for (let value = Math.floor(low / step) * step; value <= Math.ceil(high / step) * step + step / 2; value += step) {
        ticks.push(Number(value.toFixed(1)));
    }

    return ticks;
});

const x = (time) => {
    const from = Date.parse(chart.value.from);
    const to = Date.parse(chart.value.to);

    return plot.value.left + ((time - from) / (to - from)) * (plot.value.right - plot.value.left);
};

const y = (value) => {
    const low = value_ticks.value[0];
    const high = value_ticks.value.at(-1);

    return plot.value.bottom - ((value - low) / (high - low)) * (plot.value.bottom - plot.value.top);
};

const line_path = (segment) => segment.map((point, index) => `${index ? 'L' : 'M'}${x(point.time)},${y(point.value)}`).join('');

const area_path = (segment) =>
    `${line_path(segment)}L${x(segment.at(-1).time)},${plot.value.bottom}L${x(segment[0].time)},${plot.value.bottom}Z`;

// Every 6 hours over a day, each weekday (at its noon) over a week
const time_ticks = computed(() => {
    if (!chart.value) {
        return [];
    }

    const from = Date.parse(chart.value.from);
    const to = Date.parse(chart.value.to);
    const ticks = [];
    const moment = new Date(from);

    moment.setMinutes(0, 0, 0);

    for (; moment.getTime() <= to; moment.setHours(moment.getHours() + 1)) {
        const time = moment.getTime();

        if (time < from) {
            continue;
        }

        if (range.value === 'day' && moment.getHours() % 6 === 0) {
            ticks.push({ time, label: time_format.format(time) });
        }

        if (range.value === 'week' && moment.getHours() === 12) {
            ticks.push({ time, label: weekday_format.format(time) });
        }
    }

    return ticks;
});

const latest = computed(() => points.value.at(-1) ?? null);

// The point being read, by pointer or keyboard
const active = ref(null);
const active_point = computed(() => (active.value === null ? null : points.value[active.value]));

const svg = ref(null);

const point_at = (event) => {
    const pointer = event.clientX - svg.value.getBoundingClientRect().left;
    let nearest = null;

    points.value.forEach((point, index) => {
        if (nearest === null || Math.abs(x(point.time) - pointer) < Math.abs(x(points.value[nearest].time) - pointer)) {
            nearest = index;
        }
    });

    active.value = nearest;
};

const step_by = (by) => {
    if (!points.value.length) {
        return;
    }

    const from = active.value ?? points.value.length - 1;

    active.value = Math.min(Math.max(from + by, 0), points.value.length - 1);
};

// Kept over the plot, by its point
const tooltip_left = computed(() => {
    const left = x(active_point.value.time);

    return `${Math.min(Math.max(left, 64), width.value - 64)}px`;
});

const summary = computed(() => {
    const label = props.reading.control.label ?? props.reading.field;
    const over = range.value === 'day' ? 'the last 24 hours' : 'the last 7 days';

    if (!chart.value?.points.length) {
        return `${label} over ${over}: no readings yet.`;
    }

    return `${label} over ${over}: low ${value_text(chart.value.low)}, high ${value_text(chart.value.high)}, now ${value_text(latest.value.value)}.`;
});
</script>

<template>
    <figure class="reading-chart">
        <div class="reading-chart__filters">
            <SegmentedButtons v-model="range" :options="RANGES" label="Over" class="reading-chart__ranges" />

            <q-btn
                flat
                round
                :icon="as_table ? 'sym_r_show_chart' : 'sym_r_table_rows'"
                :aria-label="as_table ? 'Show the chart' : 'Show a table'"
                :aria-pressed="as_table"
                @click="as_table = !as_table"
            >
                <q-tooltip>{{ as_table ? 'Show the chart' : 'Show a table' }}</q-tooltip>
            </q-btn>
        </div>

        <!-- Kept at its height while it loads, and dimmed while it refreshes -->
        <div class="reading-chart__frame" :class="{ 'reading-chart__frame--loading': loading && chart }">
            <q-resize-observer @resize="(size) => (width = size.width)" />

            <div v-if="!chart" class="reading-chart__empty" :style="{ height: `${HEIGHT}px` }">
                <q-spinner v-if="loading" size="28px" />
            </div>

            <div v-else-if="!points.length" class="reading-chart__empty" :style="{ height: `${HEIGHT}px` }">
                <q-icon name="sym_r_show_chart" size="32px" />
                <div class="text-body2">Readings show here as the device reports them.</div>
            </div>

            <table v-else-if="as_table" class="reading-chart__table">
                <thead>
                    <tr>
                        <th scope="col">Time</th>
                        <th scope="col" class="text-right">{{ reading.control.label ?? reading.field }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="point in [...points].reverse()" :key="point.start">
                        <td>{{ stretch_text(point) }}</td>
                        <td class="text-right">{{ value_text(point.value) }}</td>
                    </tr>
                </tbody>
            </table>

            <template v-else-if="width">
                <svg
                    ref="svg"
                    class="reading-chart__svg"
                    :width="width"
                    :height="HEIGHT"
                    role="img"
                    tabindex="0"
                    :aria-label="`${summary} The arrow keys read each point.`"
                    @pointermove="point_at"
                    @pointerdown="point_at"
                    @pointerleave="active = null"
                    @focus="active = points.length - 1"
                    @blur="active = null"
                    @keydown.left.prevent="step_by(-1)"
                    @keydown.right.prevent="step_by(1)"
                >
                    <g class="reading-chart__grid">
                        <template v-for="tick in value_ticks" :key="tick">
                            <line :x1="plot.left" :x2="plot.right" :y1="y(tick)" :y2="y(tick)" />
                            <text :x="plot.left - 8" :y="y(tick)" dy="0.32em" text-anchor="end">{{ tick }}</text>
                        </template>
                    </g>

                    <g class="reading-chart__times">
                        <text v-for="tick in time_ticks" :key="tick.time" :x="x(tick.time)" :y="HEIGHT - 6" text-anchor="middle">
                            {{ tick.label }}
                        </text>
                    </g>

                    <g v-for="(segment, index) in segments" :key="index">
                        <path class="reading-chart__area" :d="area_path(segment)" />
                        <path class="reading-chart__line" :d="line_path(segment)" />

                        <!-- A point with no neighbours would draw no line -->
                        <circle
                            v-if="segment.length === 1"
                            class="reading-chart__dot"
                            :cx="x(segment[0].time)"
                            :cy="y(segment[0].value)"
                            r="3"
                        />
                    </g>

                    <template v-if="active_point">
                        <line
                            class="reading-chart__crosshair"
                            :x1="x(active_point.time)"
                            :x2="x(active_point.time)"
                            :y1="plot.top - 8"
                            :y2="plot.bottom"
                        />
                        <circle class="reading-chart__marker" :cx="x(active_point.time)" :cy="y(active_point.value)" r="4" />
                    </template>

                    <template v-else>
                        <circle class="reading-chart__marker" :cx="x(latest.time)" :cy="y(latest.value)" r="4" />
                        <text class="reading-chart__latest" :x="x(latest.time)" :y="y(latest.value) - 12" text-anchor="end">
                            {{ value_text(latest.value) }}
                        </text>
                    </template>
                </svg>

                <div v-if="active_point" class="reading-chart__tooltip" :style="{ left: tooltip_left }" aria-hidden="true">
                    <div class="reading-chart__tooltip-value">{{ value_text(active_point.value) }}</div>
                    <div class="reading-chart__tooltip-time">{{ stretch_text(active_point) }}</div>
                </div>
            </template>
        </div>

        <figcaption v-if="chart?.points.length" class="reading-chart__caption">
            Low {{ value_text(chart.low) }} · High {{ value_text(chart.high) }}
        </figcaption>
    </figure>
</template>

<style scoped>
.reading-chart {
    --chart-surface: var(--md-surface);

    margin: 0;
    width: 100%;
}

.body--dark .reading-chart {
    --chart-surface: var(--md-surface-container);
}

.reading-chart__filters {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
}

.reading-chart__ranges {
    flex: 1;
    max-width: 240px;
}

.reading-chart__frame {
    position: relative;
    transition: opacity 0.2s ease;
}

.reading-chart__frame--loading {
    opacity: 0.5;
}

.reading-chart__empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 0 24px;
    text-align: center;
    color: var(--md-on-surface-variant);
}

.reading-chart__svg {
    display: block;
    outline: none;
    touch-action: pan-y;
}

.reading-chart__svg:focus-visible {
    border-radius: 8px;
    box-shadow: 0 0 0 2px var(--tone-solid);
}

.reading-chart__grid line {
    stroke: var(--md-surface-container-highest);
    stroke-width: 1;
}

.reading-chart__grid text,
.reading-chart__times text {
    fill: var(--md-on-surface-variant);
    font-size: 12px;
    font-variant-numeric: tabular-nums;
}

.reading-chart__area {
    fill: var(--tone-solid);
    fill-opacity: 0.1;
}

.reading-chart__line {
    fill: none;
    stroke: var(--tone-solid);
    stroke-width: 2;
    stroke-linejoin: round;
    stroke-linecap: round;
}

.reading-chart__dot {
    fill: var(--tone-solid);
}

.reading-chart__marker {
    fill: var(--tone-solid);
    stroke: var(--chart-surface);
    stroke-width: 2;
}

.reading-chart__crosshair {
    stroke: var(--md-on-surface-variant);
    stroke-width: 1;
}

.reading-chart__latest {
    fill: var(--md-on-surface);
    font-size: 13px;
    font-weight: 500;
}

.reading-chart__tooltip {
    position: absolute;
    top: -6px;
    transform: translate(-50%, -100%);
    padding: 6px 10px;
    border-radius: 10px;
    background: var(--md-inverse-surface);
    color: var(--md-inverse-on-surface);
    white-space: nowrap;
    pointer-events: none;
}

.reading-chart__tooltip-value {
    font-size: 15px;
    font-weight: 600;
}

.reading-chart__tooltip-time {
    font-size: 12px;
    opacity: 0.8;
}

.reading-chart__table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
    font-variant-numeric: tabular-nums;
}

.reading-chart__table th {
    position: sticky;
    top: 0;
    padding: 8px 4px;
    background: var(--chart-surface);
    font-weight: 500;
    text-align: left;
    color: var(--md-on-surface-variant);
}

.reading-chart__table td {
    padding: 6px 4px;
    border-top: 1px solid var(--md-surface-container-highest);
}

.reading-chart__caption {
    margin-top: 8px;
    font-size: 14px;
    color: var(--md-on-surface-variant);
}
</style>
