// The device's screen as a card that rises from the bottom over the dashboard,
// which stays in sight behind it, dimmed (as in Google Home). Dragging the
// card's top down closes it, as does tapping the dimmed dashboard.
// `ref.current.close()` slides it away the same way (the close button, Android's
// back); once it's gone, `on_closed` leaves the screen.
//
// Only the card's top (the grabber and the header) drags it: its sliders and
// lists keep their own drags.
import { useCallback, useEffect, useImperativeHandle, useMemo } from 'react';
import { Pressable, StyleSheet, useWindowDimensions, View } from 'react-native';
import { GestureDetector, usePanGesture } from 'react-native-gesture-handler';
import { useTheme } from 'react-native-paper';
import Animated, { Easing, interpolate, useAnimatedStyle, useSharedValue, withSpring, withTiming } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { scheduleOnRN } from 'react-native-worklets';

// Letting go after dragging this far down (points), or flicking this fast
// (points a second), closes the card; less, and it springs back up
const CLOSE_DISTANCE = 120;
const CLOSE_SPEED = 800;

// The strip of dashboard left in sight above the card, under the status bar
const TOP_GAP = 24;

export default function DeviceCard({ ref, header, on_closed, children }) {
    const theme = useTheme();
    const insets = useSafeAreaInsets();
    const { height } = useWindowDimensions();

    // How far the card is below its place: a whole screen while it's away
    const offset = useSharedValue(height);

    // It rises as the screen opens
    useEffect(() => {
        offset.value = withTiming(0, { duration: 300, easing: Easing.out(Easing.cubic) });
    }, [offset]);

    // Slides the card down and away, then leaves the screen. A worklet, so the
    // drag can call it on the UI thread too.
    const slide_away = useCallback(() => {
        'worklet';
        offset.value = withTiming(height, { duration: 220, easing: Easing.in(Easing.cubic) }, (finished) => {
            if (finished) {
                scheduleOnRN(on_closed);
            }
        });
    }, [offset, height, on_closed]);

    useImperativeHandle(ref, () => ({ close: slide_away }), [slide_away]);

    // The card's top follows the finger down, never up past its place
    const drag_config = useMemo(
        () => ({
            activeOffsetY: 8,
            failOffsetX: [-24, 24],
            onUpdate: (event) => {
                'worklet';
                offset.value = Math.max(0, event.translationY);
            },
            onDeactivate: (event) => {
                'worklet';
                if (event.translationY > CLOSE_DISTANCE || event.velocityY > CLOSE_SPEED) {
                    slide_away();
                } else {
                    offset.value = withSpring(0, { damping: 22, stiffness: 240 });
                }
            },
        }),
        [offset, slide_away],
    );

    const drag = usePanGesture(drag_config);

    // The dashboard dims as the card rises, and brightens as it's dragged away
    const backdrop_style = useAnimatedStyle(() => ({
        opacity: interpolate(offset.value, [0, height], [1, 0], 'clamp'),
    }));

    const card_style = useAnimatedStyle(() => ({
        transform: [{ translateY: offset.value }],
    }));

    return (
        <View style={styles.screen}>
            <Animated.View style={[StyleSheet.absoluteFill, { backgroundColor: theme.colors.backdrop }, backdrop_style]}>
                <Pressable style={StyleSheet.absoluteFill} accessibilityLabel="Close" onPress={slide_away} />
            </Animated.View>

            <Animated.View
                style={[
                    styles.card,
                    { top: insets.top + TOP_GAP, paddingBottom: insets.bottom, backgroundColor: theme.colors.background },
                    card_style,
                ]}
            >
                <GestureDetector gesture={drag}>
                    <View>
                        <View style={[styles.grabber, { backgroundColor: theme.colors.onSurfaceVariant }]} />
                        {header}
                    </View>
                </GestureDetector>

                <View style={styles.content}>{children}</View>
            </Animated.View>
        </View>
    );
}

const styles = StyleSheet.create({
    screen: {
        flex: 1,
    },
    card: {
        position: 'absolute',
        left: 0,
        right: 0,
        bottom: 0,
        borderTopLeftRadius: 28,
        borderTopRightRadius: 28,
        overflow: 'hidden',
    },
    // Material 3's drag handle
    grabber: {
        alignSelf: 'center',
        width: 32,
        height: 4,
        borderRadius: 2,
        marginTop: 12,
        marginBottom: 4,
        opacity: 0.4,
    },
    content: {
        flex: 1,
    },
});
