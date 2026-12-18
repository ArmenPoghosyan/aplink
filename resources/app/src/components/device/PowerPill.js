// The power of a device without a level, like a switch: as big as a level
// would be, and lit in the device's colour while it's on
import { StyleSheet, View, useWindowDimensions } from 'react-native';
import { Pressable } from '@/components/touchables';
import { toggle } from '@/lib/haptics';
import { useTheme } from 'react-native-paper';
import FadingIcon from '@/components/FadingIcon';
import FillGradient from '@/components/device/FillGradient';
import { pill_height } from '@/components/device/PillSlider';

export default function PowerPill({ on, disabled = false, compact = false, colors, on_press }) {
    const theme = useTheme();
    const height = pill_height(useWindowDimensions().height, compact);

    return (
        <Pressable
            haptic={toggle}
            onPress={on_press}
            disabled={disabled}
            accessibilityRole="switch"
            accessibilityLabel={on ? 'Turn off' : 'Turn on'}
            accessibilityState={{ disabled, checked: on }}
            style={({ pressed }) => [
                styles.pill,
                { height, backgroundColor: theme.colors.surfaceContainerHighest },
                on && { boxShadow: `0 24px 60px -24px ${colors.solid}` },
                pressed && styles.pressed,
                disabled && styles.disabled,
            ]}
        >
            {/* Lit in the device's colour while it's on, fading in and out */}
            <View style={styles.clip}>
                <FillGradient color={on ? colors.solid : theme.colors.surfaceContainerHighest} lit={on} />
            </View>
            <FadingIcon name="power-settings-new" size={36} color={on ? colors.on_solid : theme.colors.onSurfaceVariant} />
        </Pressable>
    );
}

const styles = StyleSheet.create({
    pill: {
        alignItems: 'center',
        justifyContent: 'flex-end',
        width: 128,
        paddingBottom: 28,
        borderRadius: 40,
    },
    clip: {
        ...StyleSheet.absoluteFill,
        borderRadius: 40,
        overflow: 'hidden',
    },
    pressed: {
        transform: [{ scale: 0.98 }],
    },
    disabled: {
        opacity: 0.5,
    },
});
