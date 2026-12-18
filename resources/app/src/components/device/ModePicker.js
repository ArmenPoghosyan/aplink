// One mode of a device, e.g. a light's speed or effect, as a card. A few
// settings share the width as big buttons. A long list, like the effects, shows
// the chosen one with arrows to step through them; tapping it asks to browse all.
import { StyleSheet, View } from 'react-native';
import { Pressable } from '@/components/touchables';
import { tick } from '@/lib/haptics';
import { Text, useTheme } from 'react-native-paper';
import { MaterialIcons } from '@expo/vector-icons';
import { icon_name } from '@/lib/icons';
import { card_color, on_card_color } from '@/components/device/look';

export default function ModePicker({
    // [{ value, label }], in order
    options,
    value,
    label,
    // A Material Symbol, as the server names it
    icon = null,
    disabled = false,
    colors,
    on_change,
    on_browse,
}) {
    const theme = useTheme();

    const pick = (picked) => {
        if (picked !== value) {
            on_change(picked);
        }
    };

    return (
        <View style={[styles.card, { backgroundColor: card_color(theme) }]} accessibilityLabel={label}>
            <View style={styles.header}>
                {icon && <MaterialIcons name={icon_name(icon)} size={20} color={colors.solid} />}
                <Text variant="titleSmall">{label}</Text>
            </View>

            {options.length > 5 ? (
                <ModeStepper options={options} value={value} label={label} disabled={disabled} on_pick={pick} on_browse={on_browse} />
            ) : (
                <ModeSegments options={options} value={value} label={label} disabled={disabled} colors={colors} on_pick={pick} />
            )}
        </View>
    );
}

// A long list: the chosen one, stepped through with the arrows, round the end of the list
function ModeStepper({ options, value, label, disabled, on_pick, on_browse }) {
    const theme = useTheme();
    const index = options.findIndex((option) => option.value === value);
    const current = options[index]?.label ?? 'None';
    const button = [styles.button, { backgroundColor: on_card_color(theme) }];

    const step = (direction) => {
        const count = options.length;
        const from = index === -1 ? (direction > 0 ? -1 : 0) : index;

        on_pick(options[(from + direction + count) % count].value);
    };

    const arrow = (direction, icon, name) => (
        <Pressable
            haptic={tick}
            onPress={() => step(direction)}
            disabled={disabled}
            accessibilityRole="button"
            accessibilityLabel={`${name} ${label.toLowerCase()}`}
            style={({ pressed }) => [button, styles.step, pressed && styles.pressed, disabled && styles.disabled]}
        >
            <MaterialIcons name={icon} size={28} color={theme.colors.onSurface} />
        </Pressable>
    );

    return (
        <View style={styles.stepper}>
            {arrow(-1, 'chevron-left', 'Previous')}

            <Pressable
                onPress={on_browse}
                accessibilityRole="button"
                accessibilityHint={`Shows every ${label.toLowerCase()}`}
                style={({ pressed }) => [button, styles.current, pressed && styles.pressed]}
            >
                <Text variant="titleLarge" numberOfLines={1}>
                    {current}
                </Text>
                <Text variant="labelSmall" style={{ color: theme.colors.onSurfaceVariant }}>
                    {index === -1 ? 'Show all' : `${index + 1} of ${options.length} · Show all`}
                </Text>
            </Pressable>

            {arrow(1, 'chevron-right', 'Next')}
        </View>
    );
}

// A few settings share the width, the chosen one in the device's colour
function ModeSegments({ options, value, label, disabled, colors, on_pick }) {
    const theme = useTheme();

    return (
        <View style={styles.segments} accessibilityRole="radiogroup" accessibilityLabel={label}>
            {options.map((option) => {
                const selected = option.value === value;

                return (
                    <Pressable
                        key={option.value}
                        haptic={tick}
                        onPress={() => on_pick(option.value)}
                        disabled={disabled}
                        accessibilityRole="radio"
                        accessibilityState={{ checked: selected, disabled }}
                        style={({ pressed }) => [
                            styles.button,
                            styles.segment,
                            { backgroundColor: selected ? colors.solid : on_card_color(theme) },
                            pressed && styles.pressed,
                            disabled && styles.disabled,
                        ]}
                    >
                        <Text variant="labelLarge" numberOfLines={1} style={{ color: selected ? colors.on_solid : theme.colors.onSurface }}>
                            {option.label}
                        </Text>
                    </Pressable>
                );
            })}
        </View>
    );
}

const styles = StyleSheet.create({
    card: {
        width: '100%',
        padding: 16,
        borderRadius: 24,
    },
    header: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 8,
        marginBottom: 12,
    },
    // Shared by the arrows, the chosen setting and the segments
    button: {
        alignItems: 'center',
        justifyContent: 'center',
        borderRadius: 26,
    },
    stepper: {
        flexDirection: 'row',
        gap: 6,
    },
    step: {
        width: 52,
    },
    current: {
        flex: 1,
        minHeight: 68,
        paddingVertical: 8,
        paddingHorizontal: 12,
    },
    segments: {
        flexDirection: 'row',
        gap: 6,
    },
    segment: {
        flex: 1,
        height: 52,
        paddingHorizontal: 8,
    },
    pressed: {
        opacity: 0.8,
    },
    disabled: {
        opacity: 0.5,
    },
});
