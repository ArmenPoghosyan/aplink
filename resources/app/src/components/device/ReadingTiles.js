// What a device measures, like a temperature and a humidity, each on a tile.
// With several readings that have a chart, each tile picks the chart under
// them: the one in the chart keeps the device's colour, the others step back.
import { StyleSheet, View } from 'react-native';
import { Pressable } from '@/components/touchables';
import { Text, useTheme } from 'react-native-paper';
import { MaterialIcons } from '@expo/vector-icons';
import { icon_name } from '@/lib/icons';

// A reading's value as people read it, e.g. "25°C", "On" or "—"
function reading_text(device, reading) {
    const value = device.state[reading.field];

    if (typeof value === 'boolean') {
        return value ? 'On' : 'Off';
    }

    return value === undefined || value === null ? '—' : `${value}${reading.control.unit ?? ''}`;
}

export default function ReadingTiles({
    device,
    readings,
    // The field of the reading in the chart, when there are several to pick from
    charted_field = null,
    colors,
    on_pick,
}) {
    const theme = useTheme();
    const picks = charted_field !== null;

    return (
        <View style={styles.tiles}>
            {readings.map((reading) => {
                // Several readings: the one in the chart keeps its colour, the others step back
                const stepped_back = picks && reading.field !== charted_field;
                const can_pick = picks && reading.control.type === 'reading';
                const label = reading.control.label ?? reading.field;

                return (
                    <Pressable
                        key={reading.field}
                        onPress={() => on_pick(reading.field)}
                        disabled={!can_pick}
                        accessibilityRole={can_pick ? 'button' : 'text'}
                        accessibilityState={can_pick ? { selected: !stepped_back } : undefined}
                        style={[
                            styles.tile,
                            { backgroundColor: stepped_back ? theme.colors.surfaceContainerHigh : colors.container },
                        ]}
                    >
                        <MaterialIcons name={icon_name(reading.control.icon ?? 'sym_r_sensors')} size={24} color={colors.solid} style={styles.icon} />
                        <Text variant="displaySmall" style={{ color: stepped_back ? theme.colors.onSurface : colors.on_container }}>
                            {reading_text(device, reading)}
                        </Text>
                        <Text variant="bodyMedium" style={{ color: theme.colors.onSurfaceVariant }}>
                            {label}
                        </Text>
                    </Pressable>
                );
            })}
        </View>
    );
}

const styles = StyleSheet.create({
    tiles: {
        flexDirection: 'row',
        flexWrap: 'wrap',
        gap: 12,
        width: '100%',
    },
    tile: {
        flexGrow: 1,
        flexBasis: 140,
        gap: 4,
        padding: 20,
        borderRadius: 24,
    },
    icon: {
        marginBottom: 8,
    },
});
