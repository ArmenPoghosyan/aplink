// The button that opens a light's colour: its colour in a ring of the whole wheel
import { StyleSheet, View } from 'react-native';
import { Pressable } from '@/components/touchables';
import { useTheme } from 'react-native-paper';
import { int_to_hex } from '@/lib/devices';
import { HueRing } from '@/components/device/ColorDiscs';

const SIZE = 64;
const SWATCH = 50;

export default function ColorButton({
    // 0xRRGGBB, or null until the light has a colour
    value,
    label,
    disabled = false,
    on_press,
}) {
    const theme = useTheme();

    return (
        <Pressable
            onPress={on_press}
            disabled={disabled}
            accessibilityRole="button"
            accessibilityLabel={label}
            style={({ pressed }) => [styles.button, pressed && styles.pressed, disabled && styles.disabled]}
        >
            <HueRing size={SIZE} />
            <View
                style={[
                    styles.swatch,
                    {
                        borderColor: theme.colors.background,
                        backgroundColor: value === null ? theme.colors.surfaceContainerHighest : int_to_hex(value),
                    },
                ]}
            />
        </Pressable>
    );
}

const styles = StyleSheet.create({
    button: {
        alignItems: 'center',
        justifyContent: 'center',
        width: SIZE,
        height: SIZE,
    },
    swatch: {
        position: 'absolute',
        width: SWATCH,
        height: SWATCH,
        borderRadius: SWATCH / 2,
        borderWidth: 4,
    },
    pressed: {
        transform: [{ scale: 0.94 }],
    },
    disabled: {
        opacity: 0.4,
    },
});
