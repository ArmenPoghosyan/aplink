// What happened to a device, newest first: each change of its state, when it
// was made and who made it (see lib/history.js). Readings, like a
// temperature, aren't listed: their chart shows them.
import { useEffect, useMemo, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { ActivityIndicator, Text, useTheme } from 'react-native-paper';
import { Button } from '@/components/touchables';
import { MaterialIcons } from '@expo/vector-icons';
import { int_to_hex } from '@/lib/devices';
import { clock_text } from '@/lib/time';
import { use_app } from '@/store/app';
import { use_catalog } from '@/store/catalog';
import { use_history, use_history_of } from '@/store/history';
import { notify } from '@/store/notices';
import { VIA_ICONS, change_text, history_days, is_color, who_text } from '@/lib/history';
import { card_color } from '@/components/device/look';

export default function DeviceHistory({ device, colors }) {
    const theme = useTheme();
    const abilities = use_catalog((state) => state.abilities);
    const my_uuid = use_app((state) => state.user?.uuid);
    const history = use_history_of(device.uuid);
    const [loading, set_loading] = useState(false);

    // action is fetch (the newest changes) or fetch_more (the older ones)
    const load = async (action) => {
        set_loading(true);

        try {
            await use_history.getState()[action](device.uuid);
        } catch {
            notify("Couldn't load the history.", 'negative');
        } finally {
            set_loading(false);
        }
    };

    // On opening, and when a change made elsewhere while it's open should show up at the top
    const state_text = JSON.stringify(device.state);

    useEffect(() => {
        load('fetch');
    }, [device.uuid, state_text]);

    const days = useMemo(() => history_days(history?.changes ?? []), [history]);
    const muted = { color: theme.colors.onSurfaceVariant };

    if (!history) {
        return <View style={styles.empty}>{loading && <ActivityIndicator size="large" />}</View>;
    }

    if (!history.changes.length) {
        return (
            <View style={styles.empty}>
                <MaterialIcons name="history" size={40} color={theme.colors.onSurfaceVariant} />
                <Text variant="titleSmall" style={muted}>
                    Nothing has changed yet
                </Text>
                <Text variant="bodyMedium" style={[styles.centered, muted]}>
                    Each change shows here: what it was, when, and who made it.
                </Text>
            </View>
        );
    }

    return (
        <ScrollView contentContainerStyle={styles.history}>
            {days.map((group) => (
                <View key={group.day}>
                    <Text variant="titleSmall" style={[styles.day, muted]}>
                        {group.day}
                    </Text>

                    <View style={styles.entries}>
                        {group.entries.map((entry) => (
                            <HistoryEntry
                                key={entry.key}
                                entry={entry}
                                device={device}
                                abilities={abilities}
                                who={who_text(entry, my_uuid)}
                                colors={colors}
                            />
                        ))}
                    </View>
                </View>
            ))}

            {history.cursor && (
                <Button mode="text" loading={loading} onPress={() => load('fetch_more')} style={styles.more}>
                    Show older
                </Button>
            )}
        </ScrollView>
    );
}

// One entry: who made it, what changed, and at what time
function HistoryEntry({ entry, device, abilities, who, colors }) {
    const theme = useTheme();
    const muted = { color: theme.colors.onSurfaceVariant };

    return (
        <View style={[styles.entry, { backgroundColor: card_color(theme) }]}>
            <View style={[styles.icon, { backgroundColor: colors.container }]}>
                <MaterialIcons name={VIA_ICONS[entry.via] ?? 'touch-app'} size={20} color={colors.on_container} />
            </View>

            <View style={styles.what}>
                <View style={styles.changes}>
                    {entry.changes.map((change, index) => (
                        <View key={change.field} style={styles.change}>
                            {index > 0 && (
                                <Text variant="bodyLarge" style={[styles.dot, muted]}>
                                    ·
                                </Text>
                            )}
                            {is_color(abilities, change) && <View style={[styles.swatch, { backgroundColor: int_to_hex(change.value) }]} />}
                            <Text variant="bodyLarge">{change_text(device, abilities, change)}</Text>
                        </View>
                    ))}
                </View>
                <Text variant="bodySmall" numberOfLines={1} style={muted}>
                    {who}
                </Text>
            </View>

            <Text variant="bodySmall" style={muted}>
                {clock_text(entry.at)}
            </Text>
        </View>
    );
}

const styles = StyleSheet.create({
    history: {
        gap: 20,
        paddingHorizontal: 24,
        paddingTop: 16,
        paddingBottom: 32,
    },
    empty: {
        alignItems: 'center',
        gap: 8,
        paddingVertical: 48,
        paddingHorizontal: 16,
    },
    centered: {
        textAlign: 'center',
    },
    day: {
        marginBottom: 6,
        marginLeft: 4,
    },
    entries: {
        gap: 2,
        borderRadius: 20,
        overflow: 'hidden',
    },
    entry: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 14,
        paddingVertical: 12,
        paddingHorizontal: 16,
    },
    icon: {
        alignItems: 'center',
        justifyContent: 'center',
        width: 36,
        height: 36,
        borderRadius: 18,
    },
    what: {
        flex: 1,
        minWidth: 0,
    },
    changes: {
        flexDirection: 'row',
        flexWrap: 'wrap',
    },
    change: {
        flexDirection: 'row',
        alignItems: 'center',
    },
    dot: {
        marginHorizontal: 6,
    },
    swatch: {
        width: 12,
        height: 12,
        marginRight: 4,
        borderRadius: 6,
        borderWidth: StyleSheet.hairlineWidth,
        borderColor: 'rgba(0, 0, 0, 0.15)',
    },
    more: {
        alignSelf: 'center',
    },
});
