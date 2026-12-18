// A tall rounded slider, filled from the bottom, as Google Home's brightness:
// a soft fill in the device's colour with its icon under it. While a finger is
// on it, a line marks the fill's edge and a bubble beside it shows the level.
// Tapping anywhere on it jumps to that level and dragging follows the finger.
// on_preview(value) follows the finger, then null once it's lifted, and
// on_change(value) fires once on release. Drawn in the device's colours.
import { useRef, useState } from 'react';
import { StyleSheet, Text, View, useWindowDimensions } from 'react-native';
import { GestureDetector } from 'react-native-gesture-handler';
import { useTheme } from 'react-native-paper';
import Animated, { FadeIn, FadeOut } from 'react-native-reanimated';
import FadingIcon from '@/components/FadingIcon';
import { mix } from '@/lib/devices';
import { use_fade } from '@/lib/fade';
import { tick, tick_level } from '@/lib/haptics';
import { use_drag } from '@/components/device/use_drag';

const PILL_WIDTH = 128;
const PILL_RADIUS = 40;

// The level bubble, and its gap from the pill
const BUBBLE_HEIGHT = 44;
const BUBBLE_GAP = 12;

// How quickly the line and the bubble come and go
const SHOW = FadeIn.duration(120);
const HIDE = FadeOut.duration(120);

// The pill's height: shorter when it's compact, to leave room for other controls under it
export function pill_height(window_height, compact) {
    const [share, low, high] = compact ? [0.3, 180, 240] : [0.44, 220, 340];

    return Math.max(low, Math.min(window_height * share, high));
}

export default function PillSlider({
    value,
    min = 0,
    max = 100,
    // A switched-off device keeps its level, shown dimmed
    active = true,
    disabled = false,
    compact = false,
    // A MaterialIcons name, near the bottom
    icon = null,
    label = '',
    // After the level in the bubble, e.g. "%"
    unit = '',
    // The device's { container, on_container, solid, on_solid }
    colors,
    on_preview,
    on_change,
}) {
    const theme = useTheme();
    const height = pill_height(useWindowDimensions().height, compact);

    // The level under the finger, while it's on the slider
    const [dragged, set_dragged] = useState(null);
    const dragging = dragged !== null;
    const shown = dragged ?? value;
    const percent = ((shown - min) / (max - min)) * 100;

    const clamp = (number) => Math.min(max, Math.max(min, Math.round(number)));
    const value_at = ({ y }) => clamp(min + (1 - y / height) * (max - min));

    // The level the finger was last at, to feel each notch it passes
    const felt = useRef(null);

    const preview = (point) => {
        const level = value_at(point);

        tick_level(felt.current, level, min, max);
        felt.current = level;
        set_dragged(level);
        on_preview(level);
    };

    const drag = use_drag({
        enabled: !disabled,
        on_start: (point) => {
            tick();
            felt.current = null;
            preview(point);
        },
        on_move: preview,
        on_end: (point, cancelled) => {
            felt.current = null;
            set_dragged(null);
            on_preview(null);

            if (!cancelled) {
                on_change(value_at(point));
            }
        },
    });

    // For screen readers: a step up or down at a time
    const on_accessibility_action = ({ nativeEvent }) => {
        const step = Math.max(1, Math.round((max - min) / 10));
        const by = { increment: step, decrement: -step }[nativeEvent.actionName];

        if (by && !disabled) {
            on_change(clamp(value + by));
        }
    };

    // On: the device's soft colour, on a track with a hint of it. Off: neutral.
    const track_fade = use_fade({
        backgroundColor: active ? mix(colors.container, theme.colors.surfaceContainerHigh, 0.3) : theme.colors.surfaceContainerHighest,
    });
    const fill_fade = use_fade({
        backgroundColor: active ? colors.container : mix(theme.colors.onSurface, theme.colors.surfaceContainerHighest, 0.14),
    });

    // The bubble's middle on the fill's edge, kept beside the pill
    const bubble_top = Math.min(height - BUBBLE_HEIGHT, Math.max(0, height * (1 - percent / 100) - BUBBLE_HEIGHT / 2));

    return (
        <GestureDetector gesture={drag}>
            <View
                style={[styles.pill, { height }, disabled && styles.disabled]}
                accessible
                accessibilityRole="adjustable"
                accessibilityLabel={label}
                accessibilityState={{ disabled }}
                accessibilityValue={{ min, max, now: shown }}
                accessibilityActions={[{ name: 'increment' }, { name: 'decrement' }]}
                onAccessibilityAction={on_accessibility_action}
            >
                <Animated.View style={[styles.track, track_fade]}>
                    <Animated.View style={[styles.fill, { height: `${percent}%` }, fill_fade]}>
                        {dragging && (
                            <Animated.View
                                entering={SHOW}
                                exiting={HIDE}
                                style={[styles.edge, { backgroundColor: colors.solid }]}
                            />
                        )}
                    </Animated.View>
                </Animated.View>

                <View style={[styles.outline, { borderColor: theme.colors.outlineVariant }]} />

                {icon && (
                    <FadingIcon
                        name={icon}
                        size={28}
                        color={active ? colors.solid : theme.colors.onSurfaceVariant}
                        style={styles.icon}
                    />
                )}

                {dragging && (
                    <Animated.View
                        entering={SHOW}
                        exiting={HIDE}
                        style={[styles.bubble, { top: bubble_top, backgroundColor: theme.colors.inverseSurface }]}
                    >
                        <Text style={[styles.bubble_text, { color: theme.colors.inverseOnSurface }]}>
                            {shown}
                            {unit}
                        </Text>
                    </Animated.View>
                )}
            </View>
        </GestureDetector>
    );
}

const styles = StyleSheet.create({
    pill: {
        width: PILL_WIDTH,
    },
    track: {
        ...StyleSheet.absoluteFill,
        borderRadius: PILL_RADIUS,
        overflow: 'hidden',
    },
    fill: {
        position: 'absolute',
        left: 0,
        right: 0,
        bottom: 0,
    },
    // The fill's edge, while a finger moves it
    edge: {
        position: 'absolute',
        top: 0,
        left: 0,
        right: 0,
        height: 3,
    },
    // A thin border, drawn over the fill
    outline: {
        ...StyleSheet.absoluteFill,
        borderRadius: PILL_RADIUS,
        borderWidth: 1,
        pointerEvents: 'none',
    },
    icon: {
        position: 'absolute',
        bottom: 24,
        alignSelf: 'center',
    },
    // Left of the pill, outside it
    bubble: {
        position: 'absolute',
        right: PILL_WIDTH + BUBBLE_GAP,
        height: BUBBLE_HEIGHT,
        minWidth: 64,
        paddingHorizontal: 16,
        borderRadius: BUBBLE_HEIGHT / 2,
        alignItems: 'center',
        justifyContent: 'center',
        pointerEvents: 'none',
    },
    bubble_text: {
        fontSize: 16,
        fontWeight: '500',
    },
    disabled: {
        opacity: 0.5,
    },
});
