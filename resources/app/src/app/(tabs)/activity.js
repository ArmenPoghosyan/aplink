// What happened in the home on show, newest first: each change of its devices'
// states, which device, when, and who made it (lib/history.js).
// Readings, like a temperature, are left out: each device's charts show them.
// A change made while it's shown appears at the top. (The website's
// Pages/Activity/Index.vue.)
import { useEffect, useMemo, useRef } from 'react';
import { StyleSheet, View } from 'react-native';
import { useIsFocused } from 'expo-router';
import { MaterialIcons } from '@expo/vector-icons';
import { Text, useTheme } from 'react-native-paper';
import DayFeed from '@/components/screens/DayFeed';
import EmptyState from '@/components/screens/EmptyState';
import ToneIcon from '@/components/screens/ToneIcon';
import { VIA_ICONS, change_text, history_days, is_color, who_text } from '@/lib/history';
import { use_paged } from '@/components/screens/use_paged';
import { int_to_hex, tone_of } from '@/lib/devices';
import { icon_name } from '@/lib/icons';
import { clock_text } from '@/lib/time';
import { use_activity, use_activity_of } from '@/store/activity';
import { use_app } from '@/store/app';
import { use_catalog } from '@/store/catalog';
import { use_devices, use_devices_in_home } from '@/store/devices';
import { use_current_home } from '@/store/homes';

// How long the devices stay still after a change before the activity is fetched
// anew, so a slider being dragged is one fetch
const REFRESH_AFTER_MS = 1500;

export default function ActivityScreen() {
    const theme = useTheme();
    const home = use_current_home();
    const home_uuid = home?.uuid ?? null;
    const activity = use_activity_of(home_uuid);

    const { loading, refreshing, loading_more, load, refresh, load_more } = use_paged({
        key: home_uuid,
        fetch: use_activity.getState().fetch,
        fetch_more: use_activity.getState().fetch_more,
        has_more: Boolean(activity?.cursor),
        failure: "Couldn't load the activity.",
    });

    use_fresh_activity(home_uuid, load);

    const days = useMemo(() => (activity ? history_days(activity.changes) : null), [activity]);

    if (!home) {
        return null;
    }

    return (
        <DayFeed
            days={days}
            render_entry={(entry) => <ActivityEntry entry={entry} />}
            header={
                <Text variant="bodyMedium" style={[styles.subtitle, { color: theme.colors.onSurfaceVariant }]}>
                    Who changed what in {home.name}
                </Text>
            }
            empty={
                <EmptyState
                    icon="history"
                    title="Nothing has changed yet"
                    text="Each change of your devices shows here: what it was, when, and who made it."
                />
            }
            loading={loading}
            refreshing={refreshing}
            loading_more={loading_more}
            on_refresh={refresh}
            on_end_reached={load_more}
        />
    );
}

// Fetches the activity anew each time the tab is shown and for another home,
// and, while it's shown, once the home's devices have been still for a moment
// after a change of their states
function use_fresh_activity(home_uuid, load) {
    const is_focused = useIsFocused();
    const devices = use_devices_in_home(home_uuid);
    const states = useMemo(() => JSON.stringify(devices.map((device) => device.state)), [devices]);

    // The states last seen, so that only a change of them fetches
    const seen_states = useRef(states);

    useEffect(() => {
        if (is_focused) {
            load();
        }
    }, [is_focused, load]);

    useEffect(() => {
        if (states === seen_states.current) {
            return;
        }

        seen_states.current = states;

        // Out of sight, it's fetched when it's shown again
        if (!is_focused) {
            return;
        }

        const timer = setTimeout(load, REFRESH_AFTER_MS);

        return () => clearTimeout(timer);
    }, [states, is_focused, load]);
}

// One entry: the device's icon, its name and what changed, who changed it, and when
function ActivityEntry({ entry }) {
    const theme = useTheme();
    const device = use_devices((state) => state.devices.find((each) => each.uuid === entry.device.uuid) ?? null);
    const abilities = use_catalog((state) => state.abilities);
    const type_of = use_catalog((state) => state.type_of);
    const my_uuid = use_app((state) => state.user?.uuid);

    // The device as the store has it, for its icon, colour and modes' names; the
    // change's own name for it once it's gone
    const type = device ? type_of(device) : null;
    const muted = { color: theme.colors.onSurfaceVariant };

    return (
        <View style={styles.entry}>
            <ToneIcon icon={icon_name(type?.icon ?? 'devices_other')} tone={device ? tone_of(device, type) : 'slate'} />

            <View style={styles.entry_text}>
                <Text variant="bodyLarge">
                    <Text style={styles.device_name}>{device?.name ?? entry.device.name}</Text>
                    {entry.changes.map((change, index) => (
                        <Text key={change.field}>
                            {index === 0 ? '  ' : <Text style={muted}> · </Text>}
                            {is_color(abilities, change) ? <Text style={{ color: int_to_hex(change.value) }}>● </Text> : null}
                            {change_text(device ?? { modes: {} }, abilities, change)}
                        </Text>
                    ))}
                </Text>

                <View style={styles.who}>
                    <MaterialIcons name={VIA_ICONS[entry.via] ?? 'touch-app'} size={16} color={theme.colors.onSurfaceVariant} />
                    <Text variant="bodySmall" numberOfLines={1} style={[styles.who_text, muted]}>
                        {who_text(entry, my_uuid)}
                    </Text>
                </View>
            </View>

            <Text variant="bodySmall" style={muted}>
                {clock_text(entry.at)}
            </Text>
        </View>
    );
}

const styles = StyleSheet.create({
    subtitle: {
        marginLeft: 4,
        marginBottom: 4,
    },
    entry: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 16,
        paddingVertical: 14,
        paddingLeft: 16,
        paddingRight: 20,
    },
    entry_text: {
        flex: 1,
        minWidth: 0,
    },
    device_name: {
        fontWeight: '500',
    },
    who: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 6,
        marginTop: 2,
    },
    who_text: {
        flex: 1,
    },
});
