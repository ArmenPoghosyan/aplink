// The gestures every dashboard tile has. A tap does what the tile does
// (`on_tap`), felt as `haptic` (lib/haptics.js). Holding it still for a moment does what `on_long_press` says,
// for those who don't arrange the home; for those who do, it picks the tile
// up, which the page's own gesture does (use_reorder.js). `extra` gestures,
// like a device's sideways drag, compete with these: whichever starts first
// wins, and the others stop.
//
// Returns the gesture for <GestureDetector>, and a style that presses the tile
// in a little while a finger is on it.
import { useCompetingGestures, useLongPressGesture, useTapGesture } from 'react-native-gesture-handler';
import { useAnimatedStyle, useSharedValue, withTiming } from 'react-native-reanimated';
import { use_dashboard } from '@/components/dashboard/DashboardContext';
import { tap as tap_feel } from '@/lib/haptics';

// How long a tile is held still for a long press, as on the website
export const LONG_PRESS_MS = 450;

// How far a finger may slide and still tap, in points: further, and it was
// scrolling the page across the tile, not tapping it
const TAP_SLOP = 10;

export function use_tile_gestures({ on_tap, on_long_press, haptic = tap_feel, extra = [] }) {
    const { can_manage } = use_dashboard();

    const long_press = useLongPressGesture({
        enabled: !can_manage && Boolean(on_long_press),
        minDuration: LONG_PRESS_MS,
        runOnJS: true,
        onActivate: () => {
            tap_feel();
            on_long_press();
        },
    });

    // Pressed in while the finger is down, until it's a tap or something else
    const pressed = useSharedValue(false);

    const tap = useTapGesture({
        enabled: Boolean(on_tap),
        maxDistance: TAP_SLOP,
        runOnJS: true,
        onBegin: () => {
            pressed.value = true;
        },
        onActivate: () => {
            haptic();
            on_tap();
        },
        onFinalize: () => {
            pressed.value = false;
        },
    });

    const gesture = useCompetingGestures(long_press, ...extra, tap);

    const pressed_style = useAnimatedStyle(() => ({
        transform: [{ scale: withTiming(pressed.value ? 0.98 : 1, { duration: 150 }) }],
    }));

    return { gesture, pressed_style };
}
