// One of the user's boards: whether it's online, and once opened its details,
// its commands and every device it drives (the website's
// Components/Boards/BoardCard.vue). Closed until opened, so the boards are
// easy to scan. The MAC address can be selected and copied.
import { useMemo, useState } from 'react';
import { Platform, StyleSheet, View } from 'react-native';
import { Pressable } from '@/components/touchables';
import { MaterialIcons } from '@expo/vector-icons';
import { Divider, Text, useTheme } from 'react-native-paper';
import BoardCommands from '@/components/screens/BoardCommands';
import ToneIcon from '@/components/screens/ToneIcon';
import { card_background } from '@/components/screens/surfaces';
import { in_a_line } from '@/components/screens/words';
import { is_active, last_seen_text, mix, status_text, tone_of } from '@/lib/devices';
import { icon_name } from '@/lib/icons';
import { time_ago } from '@/lib/time';
import { use_catalog } from '@/store/catalog';
import { use_devices } from '@/store/devices';
import { use_homes } from '@/store/homes';
import { tone } from '@/theme';

// The green of an online board's dot
const ONLINE_GREEN = '#22c55e';

export default function BoardCard({ board }) {
    const theme = useTheme();
    const home = use_homes((state) => state.homes.find((each) => each.uuid === board.home_uuid) ?? null);
    const [open, set_open] = useState(false);

    return (
        <View style={[styles.card, { backgroundColor: card_background(theme) }]}>
            <Pressable
                style={styles.head}
                accessibilityRole="button"
                accessibilityState={{ expanded: open }}
                onPress={() => set_open(!open)}
            >
                <ToneIcon icon="developer-board" size={48} radius={16} icon_size={24} />

                <View style={styles.title}>
                    <Text variant="titleMedium" numberOfLines={1}>
                        {board.name}
                    </Text>
                    <Text variant="bodyMedium" numberOfLines={1} style={{ color: theme.colors.onSurfaceVariant }}>
                        {in_a_line([board.model, home?.name])}
                    </Text>
                </View>

                <OnlineBadge is_online={board.is_online} />

                <MaterialIcons name={open ? 'expand-less' : 'expand-more'} size={24} color={theme.colors.onSurfaceVariant} />
            </Pressable>

            {open ? <BoardDetails board={board} home={home} /> : null}
        </View>
    );
}

// "Online" with a green dot, or "Offline" in amber
function OnlineBadge({ is_online }) {
    const theme = useTheme();
    const amber = tone(theme, 'amber');

    const background = is_online ? mix(ONLINE_GREEN, card_background(theme), 0.16) : amber.container;
    const color = is_online ? theme.colors.onSurface : amber.on_container;

    return (
        <View style={[styles.badge, { backgroundColor: background }]}>
            <View style={[styles.dot, { backgroundColor: is_online ? ONLINE_GREEN : color }]} />
            <Text variant="labelMedium" style={{ color }}>
                {is_online ? 'Online' : 'Offline'}
            </Text>
        </View>
    );
}

// An opened board: when it was last heard from, its facts, commands and devices
function BoardDetails({ board, home }) {
    const theme = useTheme();
    const muted = { color: theme.colors.onSurfaceVariant };

    const connection = connection_text(board);
    const commands_note = commands_note_text(board, home);

    const facts = [
        { label: 'Model', value: board.model },
        { label: 'Home', value: home?.name ?? 'Not in a home' },
        { label: 'Hardware', value: board.hw_version },
        { label: 'Firmware', value: board.sw_version },
    ];

    return (
        <View style={styles.body}>
            {connection ? (
                <Text variant="bodyMedium" style={muted}>
                    {connection}
                </Text>
            ) : null}

            <View style={styles.facts}>
                {facts.map((fact) => (
                    <Fact key={fact.label} label={fact.label} value={fact.value} />
                ))}
                <Fact label="MAC address" value={board.mac_address} wide selectable />
            </View>

            <View>
                <Text variant="titleSmall" style={[styles.heading, muted]}>
                    Commands
                </Text>
                <BoardCommands board={board} disabled={Boolean(commands_note)} />
                {commands_note ? (
                    <Text variant="bodyMedium" style={[styles.note, muted]}>
                        {commands_note}
                    </Text>
                ) : null}
            </View>

            <BoardDevices board={board} />
        </View>
    );
}

// When an online board last checked in, or since when an offline one is.
// null when there's nothing to add to its badge.
function connection_text(board) {
    if (!board.is_online) {
        return `Offline · ${last_seen_text(board)}`;
    }

    return board.last_active ? `Online · last check-in ${time_ago(board.last_active)}` : null;
}

// Why the commands are off, if they are
function commands_note_text(board, home) {
    if (!home) {
        return 'Add this board to a home to send it commands.';
    }

    if (!board.can_manage) {
        return `Only the owners of ${home.name} can send it commands.`;
    }

    return board.is_online ? '' : 'Commands work again once the board is back online.';
}

// One of the board's facts, e.g. its firmware version
function Fact({ label, value, wide = false, selectable = false }) {
    const theme = useTheme();

    return (
        <View style={[styles.fact, wide && styles.fact_wide, { backgroundColor: theme.colors.surface }]}>
            <Text variant="labelMedium" style={{ color: theme.colors.onSurfaceVariant }}>
                {label}
            </Text>
            <Text
                variant="bodyLarge"
                numberOfLines={1}
                selectable={selectable}
                style={[styles.fact_value, selectable && styles.mono]}
            >
                {value ?? '—'}
            </Text>
        </View>
    );
}

// The devices the board drives, by name: each with its type, room and state
function BoardDevices({ board }) {
    const theme = useTheme();
    const all_devices = use_devices((state) => state.devices);

    const devices = useMemo(
        () => all_devices.filter((device) => device.board.uuid === board.uuid).sort((a, b) => a.name.localeCompare(b.name)),
        [all_devices, board.uuid],
    );

    return (
        <View>
            <Text variant="titleSmall" style={[styles.heading, { color: theme.colors.onSurfaceVariant }]}>
                Devices · {devices.length}
            </Text>

            {devices.length ? (
                <View style={[styles.devices, { backgroundColor: theme.colors.surface }]}>
                    {devices.map((device, index) => (
                        <View key={device.uuid}>
                            {index ? <Divider /> : null}
                            <BoardDevice device={device} />
                        </View>
                    ))}
                </View>
            ) : (
                <Text variant="bodyMedium" style={{ color: theme.colors.onSurfaceVariant }}>
                    This board hasn't reported any devices yet.
                </Text>
            )}
        </View>
    );
}

// A device of the board: its icon, name, type and room, and its state in a pill,
// in its colours while it's on
function BoardDevice({ device }) {
    const theme = useTheme();
    const abilities = use_catalog((state) => state.abilities);
    const type_of = use_catalog((state) => state.type_of);
    const type = type_of(device);
    const room_name = use_homes((state) => state.rooms.find((room) => room.uuid === device.room_uuid)?.name ?? 'No room');

    const colors = tone(theme, tone_of(device, type));
    const active = device.is_online && is_active(device, abilities);

    return (
        <View style={styles.device}>
            <MaterialIcons name={icon_name(type.icon)} size={22} color={theme.colors.onSurfaceVariant} />

            <View style={styles.device_name}>
                <Text variant="bodyLarge" numberOfLines={1} style={styles.strong}>
                    {device.name}
                </Text>
                <Text variant="bodySmall" numberOfLines={1} style={{ color: theme.colors.onSurfaceVariant }}>
                    {type.name} · {room_name}
                </Text>
            </View>

            <View style={[styles.state, { backgroundColor: active ? colors.container : theme.colors.surfaceContainerHigh }]}>
                <Text
                    variant="labelMedium"
                    numberOfLines={1}
                    style={{ color: active ? colors.on_container : theme.colors.onSurfaceVariant }}
                >
                    {status_text(device, abilities) || type.name}
                </Text>
            </View>
        </View>
    );
}

const styles = StyleSheet.create({
    card: {
        borderRadius: 28,
        overflow: 'hidden',
    },
    head: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        minHeight: 80,
        paddingVertical: 12,
        paddingLeft: 16,
        paddingRight: 16,
    },
    title: {
        flex: 1,
        minWidth: 0,
    },
    badge: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 6,
        height: 28,
        paddingHorizontal: 10,
        borderRadius: 14,
    },
    dot: {
        width: 8,
        height: 8,
        borderRadius: 4,
    },
    body: {
        gap: 24,
        paddingHorizontal: 16,
        paddingTop: 4,
        paddingBottom: 20,
    },
    facts: {
        flexDirection: 'row',
        flexWrap: 'wrap',
        justifyContent: 'space-between',
        rowGap: 8,
    },
    fact: {
        width: '49%',
        paddingVertical: 10,
        paddingHorizontal: 14,
        borderRadius: 16,
    },
    fact_wide: {
        width: '100%',
    },
    fact_value: {
        fontWeight: '500',
    },
    mono: {
        fontFamily: Platform.select({ ios: 'Menlo', default: 'monospace' }),
        letterSpacing: 0.3,
    },
    heading: {
        marginBottom: 12,
    },
    note: {
        marginTop: 8,
    },
    devices: {
        borderRadius: 20,
        overflow: 'hidden',
    },
    device: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 14,
        minHeight: 64,
        paddingVertical: 8,
        paddingHorizontal: 16,
    },
    device_name: {
        flex: 1,
        minWidth: 0,
    },
    strong: {
        fontWeight: '500',
    },
    state: {
        maxWidth: 140,
        paddingVertical: 4,
        paddingHorizontal: 12,
        borderRadius: 14,
    },
});
