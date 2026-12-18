// A big round button beside the headline: the power of a light with a level.
// In the device's colour while it's on, fading in and out.
import { StyleSheet } from 'react-native';
import Animated from 'react-native-reanimated';
import FadingIcon from '@/components/FadingIcon';
import { Pressable } from '@/components/touchables';
import { use_fade } from '@/lib/fade';
import { toggle } from '@/lib/haptics';
import { useTheme } from 'react-native-paper';

export default function RoundButton({ icon, label, on = false, disabled = false, colors, on_press }) {
    const theme = useTheme();
    const fade = use_fade({ backgroundColor: on ? colors.solid : theme.colors.surfaceContainerHighest });

    return (
        <Pressable
            haptic={toggle}
            onPress={on_press}
            disabled={disabled}
            accessibilityRole="button"
            accessibilityLabel={label}
            accessibilityState={{ disabled, checked: on }}
            style={({ pressed }) => [styles.button, pressed && styles.pressed, disabled && styles.disabled]}
        >
            <Animated.View style={[styles.face, fade]} />
            <FadingIcon name={icon} size={28} color={on ? colors.on_solid : theme.colors.onSurfaceVariant} />
        </Pressable>
    );
}

const styles = StyleSheet.create({
    button: {
        alignItems: 'center',
        justifyContent: 'center',
        width: 64,
        height: 64,
        borderRadius: 32,
    },
    // The button's colour, under its icon
    face: {
        ...StyleSheet.absoluteFill,
        borderRadius: 32,
    },
    pressed: {
        transform: [{ scale: 0.94 }],
    },
    disabled: {
        opacity: 0.4,
    },
});
