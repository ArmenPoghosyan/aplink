// A light's colour on one big disc: any colour on the colour wheel, or a white
// on the temperature disc. Tapping jumps there, dragging follows the finger and
// on_change fires once on release, with the colour as 0xRRGGBB.
import { useState } from 'react';
import { StyleSheet, View, useWindowDimensions } from 'react-native';
import { GestureDetector } from 'react-native-gesture-handler';
import { Text, useTheme } from 'react-native-paper';
import { SegmentedButtons } from '@/components/touchables';
import { int_to_hex } from '@/lib/devices';
import { HueDisc, TemperatureDisc, kelvin_at, kelvin_height } from '@/components/device/ColorDiscs';
import { TEMPERATURE_STEP, color_name, hs_to_rgb, kelvin_to_rgb, rgb_to_hs, rgb_to_kelvin } from '@/components/device/color';
import { material_icon } from '@/components/device/look';
import { use_drag } from '@/components/device/use_drag';
import { tap, tick } from '@/lib/haptics';

const TABS = [
    { value: 'color', label: 'Color', icon: material_icon('palette') },
    { value: 'temperature', label: 'Temperature', icon: material_icon('wb-incandescent') },
];

const THUMB = 52;

const RADIANS = Math.PI / 180;

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

// Points on the disc go from -1 to 1 across it, with the middle at 0.
// The colour wheel goes round from red at the top and gets paler towards its middle.
const wheel_point = (hue, saturation) => ({
    x: Math.sin(hue * RADIANS) * saturation,
    y: -Math.cos(hue * RADIANS) * saturation,
});

const wheel_hue = ({ x, y }) => (Math.atan2(x, -y) / RADIANS + 360) % 360;
const wheel_saturation = ({ x, y }) => Math.min(1, Math.hypot(x, y));

// The temperature disc only goes up and down
const temperature_point = (kelvin) => ({ x: 0, y: kelvin_height(kelvin) * 2 - 1 });
const temperature_at = ({ y }) => Math.round(kelvin_at((y + 1) / 2) / TEMPERATURE_STEP) * TEMPERATURE_STEP;

export default function ColorPicker({
    // null until the light has a colour
    value,
    disabled = false,
    on_change,
}) {
    const theme = useTheme();
    const size = Math.min(useWindowDimensions().width - 80, 360);

    // A white opens on the temperature disc
    const [tab, set_tab] = useState(value !== null && rgb_to_kelvin(value) !== null ? 'temperature' : 'color');

    // Where the thumb is being moved to, while a finger is on the disc
    const [moving, set_moving] = useState(null);

    const color_at = (point) =>
        tab === 'color' ? hs_to_rgb(wheel_hue(point), wheel_saturation(point)) : kelvin_to_rgb(temperature_at(point));

    // The finger's point on the disc. Past the edge, the colour at the edge.
    const point_at = ({ x, y }) => {
        const point = { x: (x / size) * 2 - 1, y: (y / size) * 2 - 1 };

        if (tab === 'temperature') {
            return { x: 0, y: clamp(point.y, -1, 1) };
        }

        const distance = Math.hypot(point.x, point.y);

        return distance > 1 ? { x: point.x / distance, y: point.y / distance } : point;
    };

    const drag = use_drag({
        enabled: !disabled,
        on_start: (finger) => {
            tick();
            set_moving(point_at(finger));
        },
        on_move: (finger) => set_moving(point_at(finger)),
        on_end: (finger, cancelled) => {
            set_moving(null);

            if (!cancelled) {
                tap();
                on_change(color_at(point_at(finger)));
            }
        },
    });

    // On the light's colour, or where it's being moved to. A colour has no place on
    // the temperature disc, so there the thumb waits to be tapped.
    const light_point = () => {
        if (value === null) {
            return null;
        }

        if (tab === 'color') {
            const { hue, saturation } = rgb_to_hs(value);

            return wheel_point(hue, saturation);
        }

        const kelvin = rgb_to_kelvin(value);

        return kelvin === null ? null : temperature_point(kelvin);
    };

    const thumb = moving ?? light_point();
    const picked = moving ? color_at(moving) : value;
    const picked_name = picked === null ? 'Pick a color' : color_name(picked);
    const Disc = tab === 'color' ? HueDisc : TemperatureDisc;

    return (
        <View style={styles.picker}>
            <SegmentedButtons value={tab} onValueChange={set_tab} buttons={TABS} style={styles.tabs} />

            <Text variant="titleLarge" style={styles.name}>
                {picked_name}
            </Text>

            <GestureDetector gesture={drag}>
                <View
                    style={[{ width: size, height: size }, disabled && styles.disabled]}
                    accessible
                    accessibilityRole="adjustable"
                    accessibilityLabel={tab === 'color' ? 'Color' : 'Color temperature'}
                    accessibilityValue={{ text: picked_name }}
                    accessibilityState={{ disabled }}
                >
                    <Disc size={size} edge_color={theme.colors.onSurface} />

                    {thumb && (
                        <View
                            style={[
                                styles.thumb,
                                {
                                    left: ((thumb.x + 1) / 2) * size - THUMB / 2,
                                    top: ((thumb.y + 1) / 2) * size - THUMB / 2,
                                    backgroundColor: int_to_hex(picked),
                                },
                                // A little bigger while it's moved, so it shows past the finger
                                moving && styles.thumb_moving,
                            ]}
                        />
                    )}
                </View>
            </GestureDetector>
        </View>
    );
}

const styles = StyleSheet.create({
    picker: {
        alignItems: 'center',
        gap: 24,
        width: '100%',
    },
    tabs: {
        maxWidth: 360,
    },
    name: {
        textAlign: 'center',
    },
    disabled: {
        opacity: 0.4,
    },
    thumb: {
        position: 'absolute',
        width: THUMB,
        height: THUMB,
        borderRadius: THUMB / 2,
        borderWidth: 4,
        borderColor: '#ffffff',
        boxShadow: '0 4px 14px rgba(0, 0, 0, 0.35)',
    },
    thumb_moving: {
        transform: [{ scale: 1.15 }],
    },
});
