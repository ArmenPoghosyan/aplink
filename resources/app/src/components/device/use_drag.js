// A finger on a slider, the colour disc or a chart, as one pan gesture
// (react-native-gesture-handler's hook API). The handlers get the point in the
// view the gesture is on:
//
//   on_start({ x, y })            the finger touches down
//   on_move({ x, y })             it moves, once the gesture has taken over
//   on_end({ x, y }, cancelled)   it's lifted. A tap ends too, without moving.
//                                 cancelled: something else, like the page's
//                                 scrolling, took the finger over.
//
// By default the gesture takes over from the page's scrolling as soon as the
// finger moves, as a slider should. `options` can make it wait instead (e.g.
// activeOffsetX); keep them in a constant, so the gesture isn't set up again
// on every render.
import { useMemo, useRef } from 'react';
import { usePanGesture } from 'react-native-gesture-handler';

const AT_ONCE = { minDistance: 0 };

export function use_drag({ enabled = true, on_start, on_move, on_end }, options = AT_ONCE) {
    // The newest handlers, so the gesture itself never has to change while a finger is on it
    const handlers = useRef(null);
    handlers.current = { on_start, on_move, on_end };

    // Whether the gesture took over, to tell a tap from a drag that was taken away
    const took_over = useRef(false);

    const config = useMemo(
        () => ({
            ...options,
            enabled,
            runOnJS: true,
            onBegin: (event) => {
                took_over.current = false;
                handlers.current.on_start?.({ x: event.x, y: event.y });
            },
            onActivate: () => {
                took_over.current = true;
            },
            onUpdate: (event) => handlers.current.on_move?.({ x: event.x, y: event.y }),
            onFinalize: (event) => {
                handlers.current.on_end?.({ x: event.x, y: event.y }, took_over.current && event.canceled);
            },
        }),
        [enabled, options],
    );

    return usePanGesture(config);
}
