// The board that drives a device: its name, whether it's online, and what it's
// made of. Its commands (ping, status, restart) are on the Boards screen.
import { Platform, StyleSheet, View } from 'react-native';
import { Text, useTheme } from 'react-native-paper';
import { MaterialIcons } from '@expo/vector-icons';
import { last_seen_text } from '@/lib/devices';
import { time_ago } from '@/lib/time';
import { card_color } from '@/components/device/look';

const ONLINE_GREEN = '#22c55e';

// e.g. "Online · last check-in 2 minutes ago" or "Offline · Last seen 3 hours ago"
function board_status(board, is_online) {
    if (!is_online) {
        return `Offline · ${last_seen_text(board)}`;
    }

    return board.last_active ? `Online · last check-in ${time_ago(board.last_active)}` : 'Online';
}

export default function BoardBox({ board, is_online }) {
    const theme = useTheme();
    const muted = { color: theme.colors.onSurfaceVariant };

    const facts = [
        { label: 'Model', value: board.model },
        { label: 'Hardware', value: board.hw_version },
        { label: 'Firmware', value: board.sw_version },
        // Small enough to fit whole on a phone, and can be selected to copy
        { label: 'MAC address', value: board.mac_address, mono: true },
    ];

    return (
        <View style={[styles.box, { backgroundColor: card_color(theme) }]}>
            <View style={styles.head}>
                <View style={[styles.icon, { backgroundColor: theme.colors.secondaryContainer }]}>
                    <MaterialIcons name="developer-board" size={24} color={theme.colors.onSecondaryContainer} />
                </View>

                <View style={styles.who}>
                    <Text variant="titleSmall" numberOfLines={1}>
                        {board.name}
                    </Text>
                    <View style={styles.status}>
                        <View
                            style={[
                                styles.dot,
                                is_online
                                    ? { backgroundColor: ONLINE_GREEN, boxShadow: `0 0 0 3px ${ONLINE_GREEN}40` }
                                    : { backgroundColor: theme.colors.outline },
                            ]}
                        />
                        <Text variant="bodySmall" numberOfLines={1} style={[styles.who, muted]}>
                            {board_status(board, is_online)}
                        </Text>
                    </View>
                </View>
            </View>

            <View style={[styles.facts, { backgroundColor: theme.dark ? theme.colors.surfaceContainerHighest : theme.colors.surface }]}>
                {facts.map((fact, index) => (
                    <View
                        key={fact.label}
                        style={[styles.fact, index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: theme.colors.outlineVariant }]}
                    >
                        <Text variant="bodyMedium" style={muted}>
                            {fact.label}
                        </Text>
                        <Text
                            variant="bodyMedium"
                            numberOfLines={1}
                            selectable={fact.mono}
                            style={[styles.fact_value, fact.mono && styles.mono]}
                        >
                            {fact.value ?? '—'}
                        </Text>
                    </View>
                ))}
            </View>
        </View>
    );
}

const styles = StyleSheet.create({
    box: {
        gap: 16,
        padding: 16,
        borderRadius: 24,
    },
    head: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 14,
    },
    icon: {
        alignItems: 'center',
        justifyContent: 'center',
        width: 44,
        height: 44,
        borderRadius: 14,
    },
    who: {
        flex: 1,
        minWidth: 0,
    },
    status: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 8,
        marginTop: 2,
    },
    dot: {
        width: 8,
        height: 8,
        borderRadius: 4,
    },
    facts: {
        paddingVertical: 4,
        paddingHorizontal: 16,
        borderRadius: 18,
    },
    fact: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        minHeight: 44,
    },
    fact_value: {
        flex: 1,
        textAlign: 'right',
        fontWeight: '500',
    },
    mono: {
        fontFamily: Platform.select({ ios: 'Menlo', default: 'monospace' }),
        fontSize: 13,
    },
});
