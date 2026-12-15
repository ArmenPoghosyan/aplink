import { onBeforeUnmount, ref } from 'vue';

// Drags an item to another place in its list. It starts from a long press
// (see DeviceTile) and follows the pointer until let go: the list shows the new
// order as the item passes the others, and `on_drop(list, keys)` gets the new
// order if it changed. Let go without moving, `on_hold(list, key)` is called
// instead. In the markup, the list's element has data-reorder-list with its
// name and each item's element data-reorder-key with its key.
//
// Touch screens would scroll the page instead, so bind `block_scroll` to each
// list's @touchmove: it has to be there before the finger touches down.
export function use_reorder({ on_drop, on_hold }) {
    // { list, keys, key, x, y, moved, offset_x, offset_y, width } while dragging
    const dragging = ref(null);

    // How far the pointer goes before the item counts as moved
    const MOVE_THRESHOLD = 10;
    let start_point = null;

    // Each place in the list, in page coordinates, by index. They stay where
    // they are while the items move between them.
    let places = [];
    let start_keys = [];
    let scroll_frame = null;

    const place_at = (x, y) =>
        places.findIndex((place) => x >= place.left && x <= place.right && y >= place.top && y <= place.bottom);

    const move = (x, y) => {
        const drag = dragging.value;

        if (!drag) {
            return;
        }

        drag.x = x;
        drag.y = y;

        if (Math.hypot(x - start_point.x, y - start_point.y) > MOVE_THRESHOLD) {
            drag.moved = true;
        }

        if (!drag.moved) {
            return;
        }

        const to = place_at(x + window.scrollX, y + window.scrollY);
        const from = drag.keys.indexOf(drag.key);

        if (to !== -1 && to !== from) {
            drag.keys.splice(from, 1);
            drag.keys.splice(to, 0, drag.key);
        }
    };

    // Scrolls the page while the item is held near its top or bottom edge
    const EDGE = 72;

    const scroll_near_edges = () => {
        const drag = dragging.value;

        if (!drag) {
            return;
        }

        let speed = 0;

        if (drag.y < EDGE) {
            speed = -((EDGE - drag.y) / EDGE) * 14;
        } else if (drag.y > window.innerHeight - EDGE) {
            speed = ((drag.y - (window.innerHeight - EDGE)) / EDGE) * 14;
        }

        if (speed && drag.moved) {
            window.scrollBy(0, speed);
            move(drag.x, drag.y);
        }

        scroll_frame = requestAnimationFrame(scroll_near_edges);
    };

    const on_pointermove = (event) => move(event.clientX, event.clientY);
    const on_touchmove = (event) => move(event.touches[0].clientX, event.touches[0].clientY);

    // A touch that the browser takes over still sends touch events, so only a
    // mouse or pen giving up cancels
    const on_pointercancel = (event) => {
        if (event.pointerType !== 'touch') {
            cancel();
        }
    };

    const on_keydown = (event) => {
        if (event.key === 'Escape') {
            cancel();
        }
    };

    const listeners = [
        ['pointermove', on_pointermove],
        ['pointerup', () => finish()],
        ['pointercancel', on_pointercancel],
        ['touchend', () => finish()],
        ['touchcancel', () => finish()],
        ['keydown', on_keydown],
    ];

    const stop_listening = () => {
        listeners.forEach(([type, listener]) => window.removeEventListener(type, listener));
        cancelAnimationFrame(scroll_frame);
    };

    // `list` names the list, `keys` is its order now, `key` the item picked up
    // and `x`, `y` where the pointer is
    const start = (list, keys, key, x, y) => {
        const list_element = document.querySelector(`[data-reorder-list="${list}"]`);
        const items = [...(list_element?.querySelectorAll('[data-reorder-key]') ?? [])];
        const picked = items.find((item) => item.dataset.reorderKey === key);

        if (!picked) {
            return;
        }

        places = items.map((item) => {
            const rect = item.getBoundingClientRect();

            return {
                left: rect.left + window.scrollX,
                right: rect.right + window.scrollX,
                top: rect.top + window.scrollY,
                bottom: rect.bottom + window.scrollY,
            };
        });

        const rect = picked.getBoundingClientRect();

        start_keys = [...keys];
        start_point = { x, y };
        dragging.value = {
            list,
            keys: [...keys],
            key,
            x,
            y,
            moved: false,
            offset_x: x - rect.left,
            offset_y: y - rect.top,
            width: rect.width,
        };

        listeners.forEach(([type, listener]) => window.addEventListener(type, listener));
        scroll_frame = requestAnimationFrame(scroll_near_edges);
    };

    const finish = () => {
        const drag = dragging.value;

        if (!drag) {
            return;
        }

        stop_listening();
        dragging.value = null;

        if (!drag.moved) {
            on_hold(drag.list, drag.key);
        } else if (drag.keys.join() !== start_keys.join()) {
            on_drop(drag.list, drag.keys);
        }
    };

    const cancel = () => {
        stop_listening();
        dragging.value = null;
    };

    // Keeps the page still under a finger that is moving an item
    const block_scroll = (event) => {
        if (dragging.value) {
            event.preventDefault();
            on_touchmove(event);
        }
    };

    onBeforeUnmount(stop_listening);

    return { dragging, start, block_scroll };
}
