// Colours that fade to each new one instead of jumping, as the website's CSS
// colour transitions do: a tile switched on, a light given a new colour.
//
//   const fade = use_fade({ backgroundColor: background });
//   <Animated.View style={[styles.tile, fade]} />
//
// Icons can't take an animated style (Reanimated loses them when their font
// loads), so FadingIcon steps them through the fade with use_fading_color.
import { useEffect, useRef, useState } from 'react';
import { Easing, useAnimatedStyle, withTiming } from 'react-native-reanimated';
import { mix } from '@/lib/devices';

// How long a colour takes to fade to a new one, as on the website
export const FADE_MS = 250;

const FADE = { duration: FADE_MS, easing: Easing.ease };

const IS_HEX = /^#[0-9a-f]{6}$/i;

// An animated style whose colours, e.g. { backgroundColor, color }, fade to
// each new value. The first values show at once.
export function use_fade(colors) {
    return useAnimatedStyle(() => {
        const style = {};

        for (const key of Object.keys(colors)) {
            style[key] = withTiming(colors[key], FADE);
        }

        return style;
    }, Object.values(colors));
}

// A colour (#rrggbb) that fades to each new one, for what only takes a plain
// colour. The component using it redraws while the fade runs.
export function use_fading_color(color) {
    const [shown, set_shown] = useState(color);

    // The colour on screen right now, where a new fade starts from
    const current = useRef(color);

    useEffect(() => {
        const from = current.current;

        // Only #rrggbb colours are mixed; any other changes at once
        if (from === color || !IS_HEX.test(from) || !IS_HEX.test(color)) {
            current.current = color;
            set_shown(color);

            return undefined;
        }

        const start = Date.now();
        let frame = null;

        const step = () => {
            const progress = Math.min(1, (Date.now() - start) / FADE_MS);

            current.current = progress < 1 ? mix(color, from, Easing.ease(progress)) : color;
            set_shown(current.current);

            if (progress < 1) {
                frame = requestAnimationFrame(step);
            }
        };

        frame = requestAnimationFrame(step);

        return () => cancelAnimationFrame(frame);
    }, [color]);

    return shown;
}
