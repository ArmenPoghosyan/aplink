// An automation's or a scene's run history, the latest first: each run that did
// something, what set it off (a device's change, a timer, its board being
// saved, someone running it) and the states it set (components/screens/run_text.js).
// A run made while it's shown appears at the top. (The website's
// Components/Automations/RunHistory.vue, without its board.)
import { useEffect, useMemo, useRef } from 'react';
import { StyleSheet, View } from 'react-native';
import { Stack, useLocalSearchParams } from 'expo-router';
import { Text, useTheme } from 'react-native-paper';
import DayFeed from '@/components/screens/DayFeed';
import EmptyState from '@/components/screens/EmptyState';
import ToneIcon from '@/components/screens/ToneIcon';
import { cause_of, did_text, when_text } from '@/components/screens/run_text';
import { use_paged } from '@/components/screens/use_paged';
import { day_text } from '@/lib/time';
import { use_app } from '@/store/app';
import { use_automation } from '@/store/automations';
import { use_catalog } from '@/store/catalog';
import { use_devices } from '@/store/devices';
import { use_runs, use_runs_of } from '@/store/runs';

// A Loop may run every second: the runs of a few seconds come in one fetch
const REFRESH_AFTER_MS = 2000;

export default function RunsScreen() {
    const { uuid } = useLocalSearchParams();
    const automation = use_automation(uuid);
    const history = use_runs_of(uuid);

    const { loading, refreshing, loading_more, load, refresh, load_more } = use_paged({
        key: automation ? uuid : null,
        fetch: use_runs.getState().fetch,
        fetch_more: use_runs.getState().fetch_more,
        has_more: Boolean(history?.cursor),
        failure: "Couldn't load the run history.",
    });

    useEffect(() => {
        load();
    }, [load]);

    use_refresh_on_run(automation, load);

    const days = useMemo(() => (history ? runs_by_day(history.runs) : null), [history]);

    if (!automation) {
        return (
            <View style={styles.gone}>
                <Stack.Screen options={{ title: 'Runs' }} />
                <EmptyState icon="account-tree" title="It's gone" text="This automation was removed." />
            </View>
        );
    }

    return (
        <>
            <Stack.Screen options={{ title: automation.name }} />

            <DayFeed
                days={days}
                radius={16}
                render_entry={(run) => <RunEntry run={run} automation={automation} />}
                empty={
                    <EmptyState
                        icon="history"
                        title="No runs yet"
                        text="Each time the automation does something, it shows here: what set it off and what it changed."
                    />
                }
                loading={loading}
                refreshing={refreshing}
                loading_more={loading_more}
                on_refresh={refresh}
                on_end_reached={load_more}
            />
        </>
    );
}

// The runs by day, the latest first: [{ day, entries }], each run keyed by its id
function runs_by_day(runs) {
    return runs.reduce((days, run) => {
        const day = day_text(run.at);

        if (days[days.length - 1]?.day !== day) {
            days.push({ day, entries: [] });
        }

        days[days.length - 1].entries.push({ ...run, key: run.id });

        return days;
    }, []);
}

// Fetches the runs anew a moment after the automation ran: each run is pushed
// to the app (automation.ran), and running it here tells the store too
function use_refresh_on_run(automation, load) {
    const timers = automation?.timers;

    // The timers last seen, as each run brings new ones
    const seen_timers = useRef(timers);
    const refresh_timer = useRef(null);

    useEffect(() => {
        if (timers === seen_timers.current) {
            return;
        }

        seen_timers.current = timers;

        refresh_timer.current ??= setTimeout(() => {
            refresh_timer.current = null;
            load();
        }, REFRESH_AFTER_MS);
    }, [timers, load]);

    useEffect(() => () => clearTimeout(refresh_timer.current), []);
}

// One run: what set it off, what it set, and when
function RunEntry({ run, automation }) {
    const theme = useTheme();
    const devices = use_devices((state) => state.devices);
    const abilities = use_catalog((state) => state.abilities);
    const my_uuid = use_app((state) => state.user?.uuid);

    const find_device = (uuid) => devices.find((device) => device.uuid === uuid) ?? null;
    const context = { automation, find_device, abilities, my_uuid };
    const cause = cause_of(run, context);

    return (
        <View style={styles.run}>
            <ToneIcon icon={cause.icon} size={32} icon_size={18} />

            <View style={styles.run_text}>
                <Text variant="titleSmall">{cause.text}</Text>
                <Text variant="bodyMedium">{did_text(run, context)}</Text>
                <Text variant="bodySmall" style={[styles.when, { color: theme.colors.onSurfaceVariant }]}>
                    {when_text(run)}
                </Text>
            </View>
        </View>
    );
}

const styles = StyleSheet.create({
    gone: {
        padding: 16,
    },
    run: {
        flexDirection: 'row',
        alignItems: 'flex-start',
        gap: 12,
        paddingVertical: 12,
        paddingHorizontal: 14,
    },
    run_text: {
        flex: 1,
        minWidth: 0,
    },
    when: {
        marginTop: 2,
    },
});
