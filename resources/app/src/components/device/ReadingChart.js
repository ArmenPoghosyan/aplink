// A reading's chart, like a temperature over the last 24 hours or 7 days: a
// line through its averages, with the latest one written at its end. Touching
// the chart and dragging along it reads any point; the table view lists them all.
import { useEffect, useMemo, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { GestureDetector } from 'react-native-gesture-handler';
import { ActivityIndicator, Text, useTheme } from 'react-native-paper';
import { IconButton, SegmentedButtons } from '@/components/touchables';
import Svg, { Circle, G, Line, Path, Text as SvgText } from 'react-native-svg';
import { MaterialIcons } from '@expo/vector-icons';
import { clock_text } from '@/lib/time';
import { notify } from '@/store/notices';
import { use_chart, use_readings } from '@/store/readings';
import { material_icon } from '@/components/device/look';
import { use_drag } from '@/components/device/use_drag';

const RANGES = [
    { value: 'day', label: '24 hours' },
    { value: 'week', label: '7 days' },
];

// A new reading comes every few seconds: the chart catches up at most once a minute
const REFRESH_MS = 60_000;

// Geometry, in pixels. The height takes in the times under the plot.
const HEIGHT = 200;
const TIMES_BAND = 24;
const TOP = 28;
const LEFT = 40;
const RIGHT = 12;
const TOOLTIP_WIDTH = 148;

// A sideways drag reads the chart; an up or down one scrolls the page
const SCRUB = { activeOffsetX: [-10, 10], failOffsetY: [-10, 10] };

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const weekday_text = (time) => WEEKDAYS[new Date(time).getDay()];

// The stretch a point averages, e.g. "Wed 14:30–14:40"
const stretch_text = (point) => `${weekday_text(point.start)} ${clock_text(point.start)}–${clock_text(point.end)}`;

// Round values about four steps apart, around the lowest and highest point
function value_ticks(points) {
    const values = points.map((point) => point.value);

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
}

// Every 6 hours over a day, each weekday (at its noon) over a week
function time_ticks(from, to, range) {
    const ticks = [];
    const moment = new Date(from);

    moment.setMinutes(0, 0, 0);

    for (; moment.getTime() <= to; moment.setHours(moment.getHours() + 1)) {
        const time = moment.getTime();

        if (time < from) {
            continue;
        }

        if (range === 'day' && moment.getHours() % 6 === 0) {
            ticks.push({ time, label: clock_text(time) });
        }

        if (range === 'week' && moment.getHours() === 12) {
            ticks.push({ time, label: weekday_text(time) });
        }
    }

    return ticks;
}

export default function ReadingChart({
    device,
    // The reading's ability: { field, control: { label, unit } }
    reading,
    colors,
}) {
    const theme = useTheme();
    const [range, set_range] = useState('day');
    const [as_table, set_as_table] = useState(false);
    const [loading, set_loading] = useState(false);
    const chart = use_chart(device.uuid, reading.field, range);

    // The plot's width, once it's laid out
    const [width, set_width] = useState(0);

    // Whether a fetch is on its way, read straight away by the effects below
    const fetching = useRef(false);

    const load = async () => {
        fetching.current = true;
        set_loading(true);

        try {
            await use_readings.getState().fetch({ uuid: device.uuid, field: reading.field, range });
        } catch {
            notify("Couldn't load the chart.", 'negative');
        } finally {
            fetching.current = false;
            set_loading(false);
        }
    };

    // Older than a minute, or not fetched yet
    const is_stale = () => Date.now() - (use_readings.getState().find(device.uuid, reading.field, range)?.fetched_at ?? 0) > REFRESH_MS;

    useEffect(() => {
        if (is_stale()) {
            load();
        }
    }, [device.uuid, reading.field, range]);

    // A new reading catches the chart up, at most once a minute
    const latest_reading = device.state[reading.field];

    useEffect(() => {
        if (!fetching.current && is_stale()) {
            load();
        }
    }, [latest_reading]);

    // Words for values
    const unit = reading.control.unit ?? '';
    const value_text = (value) => `${value}${unit}`;

    // Each point sits in the middle of the stretch it averages
    const points = useMemo(() => {
        const step_ms = (chart?.step ?? 0) * 1000;

        return (chart?.points ?? []).map(({ at, value }) => {
            const start = Date.parse(at);

            return { start, end: start + step_ms, time: start + step_ms / 2, value };
        });
    }, [chart]);

    // What the chart shows, in words, for screen readers
    const label = reading.control.label ?? reading.field;
    const over = range === 'day' ? 'the last 24 hours' : 'the last 7 days';
    const summary = points.length
        ? `${label} over ${over}: low ${value_text(chart.low)}, high ${value_text(chart.high)}, now ${value_text(points.at(-1).value)}.`
        : `${label} over ${over}: no readings yet.`;

    return (
        <View style={styles.chart}>
            <View style={styles.filters}>
                <SegmentedButtons value={range} onValueChange={set_range} buttons={RANGES} style={styles.ranges} />

                <IconButton
                    icon={material_icon(as_table ? 'show-chart' : 'table-rows')}
                    accessibilityLabel={as_table ? 'Show the chart' : 'Show a table'}
                    selected={as_table}
                    onPress={() => set_as_table(!as_table)}
                />
            </View>

            {/* Kept at its height while it loads, and dimmed while it refreshes */}
            <View
                style={[styles.frame, loading && chart && styles.refreshing]}
                onLayout={({ nativeEvent }) => set_width(nativeEvent.layout.width)}
            >
                {!chart ? (
                    <View style={styles.empty}>{loading && <ActivityIndicator />}</View>
                ) : !points.length ? (
                    <View style={styles.empty}>
                        <MaterialIcons name="show-chart" size={32} color={theme.colors.onSurfaceVariant} />
                        <Text variant="bodyMedium" style={[styles.empty_text, { color: theme.colors.onSurfaceVariant }]}>
                            Readings show here as the device reports them.
                        </Text>
                    </View>
                ) : as_table ? (
                    <ReadingTable points={points} label={label} value_text={value_text} />
                ) : (
                    width > 0 && (
                        <ChartPlot
                            chart={chart}
                            points={points}
                            range={range}
                            width={width}
                            colors={colors}
                            summary={summary}
                            value_text={value_text}
                        />
                    )
                )}
            </View>

            {points.length > 0 && (
                <Text variant="bodyMedium" style={[styles.caption, { color: theme.colors.onSurfaceVariant }]}>
                    Low {value_text(chart.low)} · High {value_text(chart.high)}
                </Text>
            )}
        </View>
    );
}

// The plot itself: recessive grid and times, one line in the device's colour
// with a light wash under it, and the point under the finger read out above it
function ChartPlot({ chart, points, range, width, colors, summary, value_text }) {
    const theme = useTheme();

    // The point being read, by its index, while a finger is on the chart
    const [active, set_active] = useState(null);

    const plot = { left: LEFT, right: width - RIGHT, top: TOP, bottom: HEIGHT - TIMES_BAND };
    const from = Date.parse(chart.from);
    const to = Date.parse(chart.to);
    const ticks = useMemo(() => value_ticks(points), [points]);
    const times = useMemo(() => time_ticks(from, to, range), [from, to, range]);

    const x = (time) => plot.left + ((time - from) / (to - from)) * (plot.right - plot.left);
    const y = (value) => plot.bottom - ((value - ticks[0]) / (ticks.at(-1) - ticks[0])) * (plot.bottom - plot.top);

    // The line breaks where the device didn't report
    const segments = useMemo(() => {
        const gap_ms = chart.step * 1000 * 1.5;

        return points.reduce((result, point, index) => {
            if (!index || point.time - points[index - 1].time > gap_ms) {
                result.push([]);
            }

            result.at(-1).push(point);

            return result;
        }, []);
    }, [points, chart.step]);

    const line_path = (segment) => segment.map((point, index) => `${index ? 'L' : 'M'}${x(point.time)},${y(point.value)}`).join('');

    const area_path = (segment) =>
        `${line_path(segment)}L${x(segment.at(-1).time)},${plot.bottom}L${x(segment[0].time)},${plot.bottom}Z`;

    // The point nearest the finger
    const nearest = ({ x: finger }) => {
        let found = 0;

        points.forEach((point, index) => {
            if (Math.abs(x(point.time) - finger) < Math.abs(x(points[found].time) - finger)) {
                found = index;
            }
        });

        set_active(found);
    };

    const drag = use_drag({ on_start: nearest, on_move: nearest, on_end: () => set_active(null) }, SCRUB);

    const latest = points.at(-1);
    const active_point = active === null ? null : points[active];
    const marker = active_point ?? latest;

    // The text of the grid and the times, a step back from the line
    const axis_text = { fill: theme.colors.onSurfaceVariant, fontSize: 12 };

    return (
        <GestureDetector gesture={drag}>
            <View accessible accessibilityRole="image" accessibilityLabel={summary}>
                <Svg width={width} height={HEIGHT}>
                    <G>
                        {ticks.map((tick) => (
                            <G key={tick}>
                                <Line x1={plot.left} x2={plot.right} y1={y(tick)} y2={y(tick)} stroke={theme.colors.surfaceContainerHighest} strokeWidth={1} />
                                <SvgText {...axis_text} x={plot.left - 8} y={y(tick) + 4} textAnchor="end">
                                    {String(tick)}
                                </SvgText>
                            </G>
                        ))}
                    </G>

                    <G>
                        {times.map((tick) => (
                            <SvgText key={tick.time} {...axis_text} x={x(tick.time)} y={HEIGHT - 6} textAnchor="middle">
                                {tick.label}
                            </SvgText>
                        ))}
                    </G>

                    {segments.map((segment, index) => (
                        <G key={index}>
                            <Path d={area_path(segment)} fill={colors.solid} fillOpacity={0.1} />
                            <Path d={line_path(segment)} fill="none" stroke={colors.solid} strokeWidth={2} strokeLinejoin="round" strokeLinecap="round" />

                            {/* A point with no neighbours would draw no line */}
                            {segment.length === 1 && <Circle cx={x(segment[0].time)} cy={y(segment[0].value)} r={3} fill={colors.solid} />}
                        </G>
                    ))}

                    {active_point && (
                        <Line
                            x1={x(active_point.time)}
                            x2={x(active_point.time)}
                            y1={plot.top - 8}
                            y2={plot.bottom}
                            stroke={theme.colors.onSurfaceVariant}
                            strokeWidth={1}
                        />
                    )}

                    <Circle cx={x(marker.time)} cy={y(marker.value)} r={4} fill={colors.solid} stroke={theme.colors.background} strokeWidth={2} />

                    {/* The latest value at the line's end, until a point is being read */}
                    {!active_point && (
                        <SvgText x={x(latest.time)} y={y(latest.value) - 12} textAnchor="end" fill={theme.colors.onSurface} fontSize={13} fontWeight="500">
                            {value_text(latest.value)}
                        </SvgText>
                    )}
                </Svg>

                {active_point && (
                    <View
                        style={[
                            styles.tooltip,
                            {
                                left: Math.min(Math.max(x(active_point.time) - TOOLTIP_WIDTH / 2, 0), width - TOOLTIP_WIDTH),
                                backgroundColor: theme.colors.inverseSurface,
                            },
                        ]}
                    >
                        <Text variant="titleSmall" style={{ color: theme.colors.inverseOnSurface }}>
                            {value_text(active_point.value)}
                        </Text>
                        <Text variant="bodySmall" style={[styles.tooltip_time, { color: theme.colors.inverseOnSurface }]}>
                            {stretch_text(active_point)}
                        </Text>
                    </View>
                )}
            </View>
        </GestureDetector>
    );
}

// Every point of the chart, newest first
function ReadingTable({ points, label, value_text }) {
    const theme = useTheme();
    const muted = { color: theme.colors.onSurfaceVariant };
    const border = { borderTopColor: theme.colors.surfaceContainerHighest };

    return (
        <View>
            <View style={styles.table_row}>
                <Text variant="labelLarge" style={[styles.table_time, muted]}>
                    Time
                </Text>
                <Text variant="labelLarge" style={muted}>
                    {label}
                </Text>
            </View>

            {[...points].reverse().map((point) => (
                <View key={point.start} style={[styles.table_row, styles.table_line, border]}>
                    <Text variant="bodyMedium" style={styles.table_time}>
                        {stretch_text(point)}
                    </Text>
                    <Text variant="bodyMedium">{value_text(point.value)}</Text>
                </View>
            ))}
        </View>
    );
}

const styles = StyleSheet.create({
    chart: {
        width: '100%',
    },
    filters: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 8,
        marginBottom: 8,
    },
    ranges: {
        flex: 1,
        maxWidth: 240,
    },
    frame: {
        minHeight: HEIGHT,
        zIndex: 1,
    },
    refreshing: {
        opacity: 0.5,
    },
    empty: {
        height: HEIGHT,
        alignItems: 'center',
        justifyContent: 'center',
        gap: 8,
        paddingHorizontal: 24,
    },
    empty_text: {
        textAlign: 'center',
    },
    // Over the chart's filters, so it never covers the line
    tooltip: {
        position: 'absolute',
        bottom: HEIGHT + 6,
        width: TOOLTIP_WIDTH,
        paddingVertical: 6,
        paddingHorizontal: 10,
        borderRadius: 10,
    },
    tooltip_time: {
        opacity: 0.8,
    },
    table_row: {
        flexDirection: 'row',
        paddingVertical: 6,
        paddingHorizontal: 4,
    },
    table_line: {
        borderTopWidth: StyleSheet.hairlineWidth,
    },
    table_time: {
        flex: 1,
    },
    caption: {
        marginTop: 8,
    },
});
