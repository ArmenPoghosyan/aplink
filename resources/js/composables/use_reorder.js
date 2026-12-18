import { onBeforeUnmount, ref } from 'vue';

// Drags an item to another place in its list. It starts from a long press
// (see DeviceTile) and follows the pointer until let go: the list shows the new
// order as the item passes the others, and `on_drop(list, keys)` gets the new
// order if it changed. Let go without moving, `on_hold(list, key)` is called
// instead. In the markup, the list's element has data-reorder-list with its
// name and each of its own items' elements data-reorder-key with its key.
//
// Items can also be dropped into each other, where `can_merge(list, key,
// target)` says so: held over the middle of the target for a moment, it
// becomes `dragging.merge_target`, and letting go there calls
// `on_merge(list, key, target)`. The two then swap places only once the
// pointer is past the target's middle, on its far side.
//
// Touch screens would scroll the page instead, so bind `block_scroll` to each
// list's @touchmove: it has to be there before the finger touches down.
export function use_reorder({ on_drop, on_hold, on_merge = () => {}, can_merge = () => false }) {
    // { list, keys, key, x, y, moved, merge_target, offset_x, offset_y, width } while dragging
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

    // How far the pointer is through a place, from 0 on the side the item
    // comes from to 1 on the other: across it for a place in the same row,
    // down or up it for one in another
    const progress_through = (place, from_place, x, y, forward) => {
        const progress =
            place.top === from_place.top
                ? (x - place.left) / (place.right - place.left)
                : (y - place.top) / (place.bottom - place.top);

        return forward ? progress : 1 - progress;
    };

    // The target held over, and when it becomes the merge target
    const MERGE_DELAY = 500;
    let hovered_key = null;
    let hover_timer = null;

    const hover = (key) => {
        if (key === hovered_key) {
            return;
        }

        clearTimeout(hover_timer);
        hovered_key = key;
        dragging.value.merge_target = null;

        if (key) {
            hover_timer = setTimeout(() => {
                if (dragging.value && hovered_key === key) {
                    dragging.value.merge_target = key;
                }
            }, MERGE_DELAY);
        }
    };

    const swap = (from, to) => {
        const keys = dragging.value.keys;
        const [key] = keys.splice(from, 1);

        keys.splice(to, 0, key);
    };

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

        const page_x = x + window.scrollX;
        const page_y = y + window.scrollY;
        const to = place_at(page_x, page_y);
        const from = drag.keys.indexOf(drag.key);

        if (to === -1 || to === from) {
            hover(null);
            return;
        }

        const target = drag.keys[to];

        if (!can_merge(drag.list, drag.key, target)) {
            hover(null);
            swap(from, to);
            return;
        }

        // The near side does nothing, so the middle can be reached
        const progress = progress_through(places[to], places[from], page_x, page_y, to > from);

        if (progress < 0.3) {
            hover(null);
        } else if (progress <= 0.7) {
            hover(target);
        } else {
            hover(null);
            swap(from, to);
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
        clearTimeout(hover_timer);
        hovered_key = null;
    };

    // `list` names the list, `keys` is its order now, `key` the item picked up
    // and `x`, `y` where the pointer is
    const start = (list, keys, key, x, y) => {
        const list_element = document.querySelector(`[data-reorder-list="${list}"]`);
        // Only its own items, not those of a list inside one of them
        const items = [...(list_element?.querySelectorAll(':scope > [data-reorder-key]') ?? [])];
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
            merge_target: null,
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
        } else if (drag.merge_target) {
            on_merge(drag.list, drag.key, drag.merge_target);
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
