// Ping, Status and Restart for a board (the website's
// Components/Boards/BoardCommands.vue). The server waits for the board's
// answer, a few seconds at most, and a status shows what the board reported.
// Restarting is confirmed first.
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Pressable } from '@/components/touchables';
import { MaterialIcons } from '@expo/vector-icons';
import { ActivityIndicator, Divider, Text, useTheme } from 'react-native-paper';
import ConfirmDialog from '@/components/screens/ConfirmDialog';
import { error_message } from '@/api';
import { use_boards } from '@/store/boards';
import { notify } from '@/store/notices';
import { tone } from '@/theme';

// How long a board has been running, e.g. "3 d 4 h", "2 h 15 min", "40 s"
function uptime_text(seconds) {
    const days = Math.floor(seconds / 86400);
    const hours = Math.floor((seconds % 86400) / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);

    if (days) {
        return `${days} d ${hours} h`;
    }

    if (hours) {
        return `${hours} h ${minutes} min`;
    }

    return minutes ? `${minutes} min` : `${seconds} s`;
}

// Wi-Fi signal strength in words, from its RSSI in dBm
const signal_quality = (rssi) => (rssi >= -60 ? 'Strong' : rssi >= -70 ? 'Good' : rssi >= -80 ? 'Fair' : 'Weak');

// Wi-Fi signal icon, from its RSSI in dBm
const signal_icon = (rssi) =>
    rssi >= -60 ? 'network-wifi' : rssi >= -70 ? 'network-wifi-3-bar' : rssi >= -80 ? 'network-wifi-2-bar' : 'network-wifi-1-bar';

// What a board said about itself. A chip without a temperature sensor sends no temperature.
function status_facts(status) {
    return [
        { icon: 'wifi', label: 'Wi-Fi network', value: status.ssid },
        { icon: signal_icon(status.rssi), label: 'Signal', value: `${signal_quality(status.rssi)} · ${status.rssi} dBm` },
        { icon: 'timer', label: 'Uptime', value: uptime_text(status.uptime) },
        ...(status.temperature === undefined
            ? []
            : [{ icon: 'thermostat', label: 'Chip temperature', value: `${Number(status.temperature).toFixed(1)} °C` }]),
    ];
}

// `disabled` while the board can't take commands, e.g. while it's offline
export default function BoardCommands({ board, disabled }) {
    // The command on its way, and the last status the board sent
    const [sending, set_sending] = useState(null);
    const [status, set_status] = useState(null);
    const [confirming_restart, set_confirming_restart] = useState(false);

    // Resolves to what the board answered, or null once the user is told it failed
    const send_command = async (command) => {
        set_sending(command);

        try {
            return await use_boards.getState().command(board.uuid, command);
        } catch (error) {
            notify(error_message(error, `Couldn't reach ${board.name}.`), 'negative');

            return null;
        } finally {
            set_sending(null);
        }
    };

    const ping = async () => {
        const data = await send_command('ping');

        if (data) {
            notify(data.message, 'positive');
        }
    };

    const show_status = async () => {
        const data = await send_command('status');

        if (data) {
            set_status(data.status);
        }
    };

    const restart = async () => {
        const data = await send_command('restart');

        if (data) {
            set_status(null);
            notify(data.message);
        }
    };

    const commands = [
        { name: 'ping', label: 'Ping', icon: 'network-ping', run: ping },
        { name: 'status', label: 'Status', icon: 'monitor-heart', run: show_status },
        { name: 'restart', label: 'Restart', icon: 'restart-alt', run: () => set_confirming_restart(true), danger: true },
    ];

    return (
        <View style={styles.commands}>
            <View style={styles.actions}>
                {commands.map((command) => (
                    <CommandButton
                        key={command.name}
                        command={command}
                        busy={sending === command.name}
                        disabled={disabled || Boolean(sending)}
                    />
                ))}
            </View>

            {status ? <StatusFacts facts={status_facts(status)} /> : null}

            <ConfirmDialog
                visible={confirming_restart}
                title={`Restart ${board.name}?`}
                message="Its devices stop for a few seconds while it starts again."
                confirm_label="Restart"
                danger
                on_confirm={restart}
                on_dismiss={() => set_confirming_restart(false)}
            />
        </View>
    );
}

// A tonal square with its icon in a circle over its name; a spinner while it's on its way
function CommandButton({ command, busy, disabled }) {
    const theme = useTheme();
    const colors = command.danger
        ? tone(theme, 'rose')
        : { container: theme.colors.primaryContainer, on_container: theme.colors.onPrimaryContainer };

    return (
        <Pressable
            style={({ pressed }) => [
                styles.command,
                { backgroundColor: theme.dark ? theme.colors.surfaceContainerHighest : theme.colors.surface },
                pressed && styles.pressed,
                disabled && !busy && styles.disabled,
            ]}
            disabled={disabled}
            accessibilityRole="button"
            accessibilityLabel={command.label}
            onPress={command.run}
        >
            <View style={[styles.command_icon, { backgroundColor: colors.container }]}>
                {busy ? (
                    <ActivityIndicator size={20} color={colors.on_container} />
                ) : (
                    <MaterialIcons name={command.icon} size={22} color={colors.on_container} />
                )}
            </View>
            <Text variant="labelLarge">{command.label}</Text>
        </Pressable>
    );
}

// What the board said about itself, a fact to a line
function StatusFacts({ facts }) {
    const theme = useTheme();

    return (
        <View style={[styles.facts, { backgroundColor: theme.dark ? theme.colors.surfaceContainerHighest : theme.colors.surface }]}>
            {facts.map((fact, index) => (
                <View key={fact.label}>
                    {index ? <Divider /> : null}
                    <View style={styles.fact}>
                        <MaterialIcons name={fact.icon} size={20} color={theme.colors.onSurfaceVariant} />
                        <Text variant="bodyMedium" style={{ color: theme.colors.onSurfaceVariant }}>
                            {fact.label}
                        </Text>
                        <Text variant="bodyMedium" numberOfLines={1} style={styles.fact_value}>
                            {fact.value}
                        </Text>
                    </View>
                </View>
            ))}
        </View>
    );
}

const styles = StyleSheet.create({
    commands: {
        gap: 12,
    },
    actions: {
        flexDirection: 'row',
        gap: 8,
    },
    command: {
        flex: 1,
        alignItems: 'center',
        gap: 8,
        paddingTop: 14,
        paddingBottom: 12,
        paddingHorizontal: 8,
        borderRadius: 20,
    },
    pressed: {
        transform: [{ scale: 0.96 }],
    },
    disabled: {
        opacity: 0.45,
    },
    command_icon: {
        alignItems: 'center',
        justifyContent: 'center',
        width: 44,
        height: 44,
        borderRadius: 22,
    },
    facts: {
        paddingHorizontal: 16,
        paddingVertical: 4,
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
        fontWeight: '500',
        textAlign: 'right',
    },
});
