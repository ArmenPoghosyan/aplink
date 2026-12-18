import { onBeforeUnmount } from 'vue';

// Holding a tile still for a moment calls `on_long_press(x, y)`, where the
// pointer is. Bind `press_handlers` with v-on on the tile, and ask
// `was_long_press()` in its click handler: the click that ends a long press
// shouldn't do what a tap does.
export function use_long_press(on_long_press) {
    const LONG_PRESS_MS = 450;
    let press = null;
    let suppress_click = false;

    const suppress_next_click = () => {
        const release = () => setTimeout(() => (suppress_click = false));

        suppress_click = true;

        // A touch the browser took over ends without a pointerup
        window.addEventListener('pointerup', release, { once: true });
        window.addEventListener('touchend', release, { once: true });
    };

    const end_press = () => {
        clearTimeout(press?.timer);
        press = null;
    };

    const on_pointerdown = (event) => {
        if (event.button !== 0) {
            return;
        }

        press = {
            x: event.clientX,
            y: event.clientY,
            timer: setTimeout(() => {
                const { x, y } = press;

                end_press();
                suppress_next_click();
                navigator.vibrate?.(10);
                on_long_press(x, y);
            }, LONG_PRESS_MS),
        };
    };

    // Moving is not holding still
    const on_pointermove = (event) => {
        if (press && Math.hypot(event.clientX - press.x, event.clientY - press.y) > 8) {
            end_press();
        }
    };

    onBeforeUnmount(end_press);

    return {
        press_handlers: {
            pointerdown: on_pointerdown,
            pointermove: on_pointermove,
            pointerup: end_press,
            pointercancel: end_press,
        },
        was_long_press: () => suppress_click,
    };
}
