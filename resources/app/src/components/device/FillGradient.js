// The lit part of a slider or the power pill, over the whole of the view it's
// in: `color` at the bottom, lighter towards the top, as the website's
// linear-gradient(to top, solid, 62% solid + white). Drawn as the colour with a
// white wash over it, so a new colour fades in (lib/fade.js). With `lit`
// false the wash fades out and `color` is plain, e.g. a switched-off slider's
// grey.
import { StyleSheet } from 'react-native';
import Animated, { useAnimatedStyle, withTiming } from 'react-native-reanimated';
import { FADE_MS, use_fade } from '@/lib/fade';

export default function FillGradient({ color, lit = true }) {
    const color_fade = use_fade({ backgroundColor: color });
    const wash_fade = useAnimatedStyle(() => ({ opacity: withTiming(lit ? 1 : 0, { duration: FADE_MS }) }), [lit]);

    return (
        <Animated.View style={[StyleSheet.absoluteFill, color_fade]}>
            <Animated.View style={[StyleSheet.absoluteFill, styles.wash, wash_fade]} />
        </Animated.View>
    );
}

const styles = StyleSheet.create({
    // 38% white at the top, none at the bottom: what the website mixes in
    wash: {
        backgroundImage: 'linear-gradient(to top, rgba(255, 255, 255, 0), rgba(255, 255, 255, 0.38))',
    },
});
