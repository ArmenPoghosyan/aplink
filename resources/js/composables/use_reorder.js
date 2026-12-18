import { onBeforeUnmount, ref } from 'vue';
import { COLUMNS, in_middle, nearest_place, place_rect, put_at, rows_of, same_layout } from '@/lib/tile_layout';

// Moves a tile around its grid (lib/tile_layout.js). It starts from a long
// press (see DeviceTile) and follows the pointer until let go: the grid shows
// where it would land, the nearest cells to where it's held, and the tiles in
// the way make room below it once it rests there a moment. `on_drop(list,
// layout)` gets the list's new layout if it changed. Let go without moving,
// `on_hold(list, key)` is called instead. `layout_of(list)` gives a list's
// layout now. In the markup, the grid's element has data-reorder-list with
// its list's name, each of its own tiles' elements data-reorder-key with its
// key, and its cells are --tile-row tall, with its gap between them.
//
// Tiles can also be dropped into each other, where `can_merge(list, key,
// target)` says so: held over the middle of the target for a moment, it
// becomes `dragging.merge_target`, and letting go there calls `on_merge(list,
// key, target)`. The tiles in the way wait a moment before they move, so that
// a target's middle can be reached.
//
// Touch screens would scroll the page instead, so bind `block_scroll` to each
// list's @touchmove: it has to be there before the finger touches down.
export function use_reorder({ layout_of, on_drop, on_hold, on_merge = () => {}, can_merge = () => false }) {
    // What the page shows while a tile is moved: { list, key, layout,
    // merge_target, x, y, offset_x, offset_y, width, height, place }, with
    // where the pointer is, where it is in the tile, and the tile's size
    const dragging = ref(null);

    // How far the pointer goes before the tile counts as moved
    const MOVE_THRESHOLD = 10;

    // How long a tile is held over another before it can be dropped into it
    const MERGE_DELAY = 500;

    // How long a tile rests over others before they make room for it
    const PUSH_DELAY = 250;

    // The rest of the drag: the layout it started from, the tile's size,
    // where it would land now and at most how low, where the pointer started,
    // and the tile held over
    let drag = null;

    let hover_timer = null;
    let push_timer = null;
    let scroll_frame = null;

    // The list's grid on the screen now, and its cells' size
    const grid_of = (list) => {
        const element = document.querySelector(`[data-reorder-list="${list}"]`);

        if (!element) {
            return null;
        }

        const rect = element.getBoundingClientRect();
        const style = getComputedStyle(element);
        const gap = parseFloat(style.columnGap) || 0;

        return {
            rect,
            metrics: {
                column_width: (rect.width - gap * (COLUMNS - 1)) / COLUMNS,
                row_height: parseFloat(style.getPropertyValue('--tile-row')),
                gap,
            },
        };
    };

    // The tile held over, which becomes the merge target after a moment
    const hover = (key) => {
        if (key === drag.hovered) {
            return;
        }

        clearTimeout(hover_timer);
        drag.hovered = key;
        dragging.value.merge_target = null;

        if (key) {
            hover_timer = setTimeout(() => {
                if (dragging.value && drag?.hovered === key) {
                    dragging.value.merge_target = key;
                }
            }, MERGE_DELAY);
        }
    };

    const show = (layout) => {
        if (dragging.value) {
            dragging.value.layout = layout;
        }
    };

    const move = (x, y) => {
        const shown = dragging.value;

        if (!shown) {
            return;
        }

        shown.x = x;
        shown.y = y;

        if (Math.hypot(x - drag.start_point.x, y - drag.start_point.y) > MOVE_THRESHOLD) {
            drag.moved = true;
        }

        const grid = drag.moved ? grid_of(drag.list) : null;

        if (!grid) {
            return;
        }

        const grid_x = x - grid.rect.left;
        const grid_y = y - grid.rect.top;
        const target = tile_at(shown.layout, grid.metrics, grid_x, grid_y, drag.key);

        if (target && can_merge(drag.list, drag.key, target) && in_middle(place_rect(shown.layout[target], grid.metrics), grid_x, grid_y)) {
            // Those that were about to make room stay, until it leaves the middle
            clearTimeout(push_timer);
            drag.place = shown.layout[drag.key];
            hover(target);
            return;
        }

        hover(null);

        const place = nearest_place(grid_x - shown.offset_x, grid_y - shown.offset_y, drag.size, grid.metrics, drag.last_row);

        if (place.x === drag.place.x && place.y === drag.place.y) {
            return;
        }

        drag.place = place;

        // Into free cells at once; onto others, once it rests there
        const layout = put_at(drag.base, drag.key, place);
        const pushes = Object.keys(layout).some((key) => key !== drag.key && layout[key].y !== drag.base[key].y);

        clearTimeout(push_timer);

        if (pushes) {
            push_timer = setTimeout(() => show(layout), PUSH_DELAY);
        } else {
            show(layout);
        }
    };

    // Scrolls the page while the tile is held near its top or bottom edge
    const EDGE = 72;

    const scroll_near_edges = () => {
        const shown = dragging.value;

        if (!shown) {
            return;
        }

        let speed = 0;

        if (shown.y < EDGE) {
            speed = -((EDGE - shown.y) / EDGE) * 14;
        } else if (shown.y > window.innerHeight - EDGE) {
            speed = ((shown.y - (window.innerHeight - EDGE)) / EDGE) * 14;
        }

        if (speed && drag.moved) {
            window.scrollBy(0, speed);
            move(shown.x, shown.y);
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
        clearTimeout(push_timer);
    };

    // `list` names the list, `key` is the tile picked up and `x`, `y` where the pointer is
    const start = (list, key, x, y) => {
        const list_element = document.querySelector(`[data-reorder-list="${list}"]`);
        // Only its own tiles, not those of a grid inside one of them
        const picked = list_element?.querySelector(`:scope > [data-reorder-key="${key}"]`);
        const base = layout_of(list);

        if (!picked || !base[key]) {
            return;
        }

        const rect = picked.getBoundingClientRect();
        const others = Object.keys(base).filter((each) => each !== key);

        drag = {
            list,
            key,
            base,
            size: { w: base[key].w, h: base[key].h },
            place: base[key],
            last_row: rows_of(others.map((each) => base[each])),
            start_point: { x, y },
            moved: false,
            hovered: null,
        };

        dragging.value = {
            list,
            key,
            layout: base,
            merge_target: null,
            x,
            y,
            offset_x: x - rect.left,
            offset_y: y - rect.top,
            width: rect.width,
            height: rect.height,
            place: base[key],
        };

        listeners.forEach(([type, listener]) => window.addEventListener(type, listener));
        scroll_frame = requestAnimationFrame(scroll_near_edges);
    };

    const finish = () => {
        const shown = dragging.value;
        const ended = drag;

        if (!shown) {
            return;
        }

        stop_listening();
        dragging.value = null;
        drag = null;

        if (!ended.moved) {
            on_hold(ended.list, ended.key);
            return;
        }

        if (shown.merge_target) {
            on_merge(ended.list, ended.key, shown.merge_target);
            return;
        }

        // Where it was let go, even if the others hadn't made room yet
        const layout = put_at(ended.base, ended.key, ended.place);

        if (!same_layout(layout, ended.base)) {
            on_drop(ended.list, layout);
        }
    };

    const cancel = () => {
        stop_listening();
        dragging.value = null;
        drag = null;
    };

    // Keeps the page still under a finger that is moving a tile
    const block_scroll = (event) => {
        if (dragging.value) {
            event.preventDefault();
            on_touchmove(event);
        }
    };

    onBeforeUnmount(stop_listening);

    return { dragging, start, block_scroll };
}

// The tile of the layout at `x`, `y` on its grid, other than `except`, or undefined
function tile_at(layout, metrics, x, y, except) {
    return Object.keys(layout).find((key) => {
        if (key === except) {
            return false;
        }

        const rect = place_rect(layout[key], metrics);

        return x >= rect.x && x <= rect.x + rect.width && y >= rect.y && y <= rect.y + rect.height;
    });
}
