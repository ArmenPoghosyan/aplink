// Haptic feedback: the small taps the phone gives under the finger. This is
// the one place that decides how each kind of touch feels. A phone without a
// vibration motor, or with touch feedback turned off, simply feels nothing.
//
// On Android these are the system's own touch effects, not the vibration
// motor driven directly, which feels strong: the lightest tick for taps and
// notches, a soft one for switching. They follow the phone's own touch
// feedback setting. On iOS they are the Taptic Engine's softest styles.
import { Platform } from 'react-native';
import * as Haptics from 'expo-haptics';

const android = Platform.OS === 'android';

// A haptic that couldn't play is never an error worth showing
const quietly = (promise) => promise.catch(() => {});

// Plays an Android system touch effect
const system = (type) => quietly(Haptics.performAndroidHapticsAsync(type));

// Plays an iOS impact of the given style
const impact = (style) => quietly(Haptics.impactAsync(style));

// A button, a tile or a row pressed
export const tap = () => (android
    ? system(Haptics.AndroidHaptics.Clock_Tick)
    : impact(Haptics.ImpactFeedbackStyle.Soft));

// Something switched on or off
export const toggle = () => (android
    ? system(Haptics.AndroidHaptics.Context_Click)
    : impact(Haptics.ImpactFeedbackStyle.Soft));

// A setting picked, or a level passing a notch while it's dragged
export const tick = () => (android
    ? system(Haptics.AndroidHaptics.Clock_Tick)
    : quietly(Haptics.selectionAsync()));

// A tile picked up to be moved
export const lift = () => (android
    ? system(Haptics.AndroidHaptics.Context_Click)
    : impact(Haptics.ImpactFeedbackStyle.Light));

// Something failed, e.g. a device that couldn't be reached (Android 11 and up)
export const failure = () => (android
    ? system(Haptics.AndroidHaptics.Reject)
    : quietly(Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error)));

// A level dragged from `from` to `to` ticks each time it passes a tenth of the
// way between min and max, so the finger feels it move like a dimmer's notches
export function tick_level(from, to, min, max) {
    const tenth = (value) => Math.floor(((value - min) / (max - min || 1)) * 10);

    if (from !== null && from !== undefined && tenth(from) !== tenth(to)) {
        tick();
    }
}
