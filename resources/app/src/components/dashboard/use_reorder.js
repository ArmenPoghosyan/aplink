// Moving the dashboard's tiles around their grids: the website's
// composables/use_reorder.js for touch screens. Holding a finger still on a
// tile for a moment picks it up, and it follows the finger until let go. Its
// place on its list's grid (lib/tile_layout.js) shows where it would land,
// the nearest cells to where it's held, and the tiles in the way make room
// below it once it rests there a moment. Let go, `on_drop(list, layout)` gets
// the list's new layout if it changed. Let go without moving, `on_hold(list,
// key)` is called instead. `layout_of(list)` gives a list's layout now.
//
// Tiles can also be dropped into each other, where `can_merge(list, key,
// target)` says so: held over the middle of the target for a moment, it
// becomes the merge target, and letting go there calls `on_merge(list, key,
// target)`. The tiles in the way wait a moment before they move, so that a
// target's middle can be reached.
//
// The page scrolls while the tile is held near its top or bottom edge.
//
// The finger is followed by one gesture on the whole page (`gesture`, for the
// screen's <GestureDetector>), not by the tiles, whose views come and go. The
// grid of the held tile's list is measured on the screen when it's picked up,
// and the finger is followed on it from there: by how far it has moved and how
// far the page has scrolled since. While a tile of a room is moved, the room's
// open groups are drawn closed, which leaves its grid where it is. `enabled`
// is false for those who don't arrange the home.
//
// Returns { dragging, reorder, gesture }: the drag for the screen to draw, the
// functions and shared values the grids and page use, which stay the same,
// and the page's gesture.
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { usePanGesture } from 'react-native-gesture-handler';
import { useSharedValue } from 'react-native-reanimated';
import { scheduleOnRN } from 'react-native-worklets';
import { LONG_PRESS_MS } from '@/components/dashboard/use_tile_gestures';
import { lift, tap, tick } from '@/lib/haptics';
import { in_middle, nearest_place, place_rect, put_at, rows_of, same_layout } from '@/lib/tile_layout';

// How far the finger goes before the tile counts as moved
const MOVE_THRESHOLD = 10;

// How long a tile is held over another before it can be dropped into it
const MERGE_DELAY = 500;

// How long a tile rests over others before they make room for it
const PUSH_DELAY = 250;

// How near the page's edges the finger scrolls it, and how fast at most
const EDGE = 72;
const MAX_SCROLL_SPEED = 14;

export function use_reorder(options) {
    // The newest callbacks, for the functions below, which stay the same
    const latest = useRef(options);

    useLayoutEffect(() => {
        latest.current = options;
    });

    const [dragging, set_dragging] = useState(null);

    // How far the finger has moved since it picked the tile up, set on the UI
    // thread for the held tile to follow, and the pan's own translation then
    const moved_x = useSharedValue(0);
    const moved_y = useSharedValue(0);
    const pan_start_x = useSharedValue(0);
    const pan_start_y = useSharedValue(0);

    const [reorder] = useState(() =>
        create_reorder({ latest, set_dragging, shared: { moved_x, moved_y, pan_start_x, pan_start_y } }),
    );

    useEffect(() => reorder.cancel, [reorder]);

    const gesture = use_page_gesture(reorder, Boolean(options.enabled));

    return { dragging, reorder, gesture };
}

// Holding a finger still on the page picks up the tile under it, and the
// copy under the finger follows it on the UI thread until it lets go. Where
// the tile goes on its grid is worked out on the JS thread. The gesture's
// settings stay the same while a tile is moved, so it isn't set up again.
function use_page_gesture(reorder, enabled) {
    const { moved_x, moved_y, pan_start_x, pan_start_y, pick_up, move, drop } = reorder;

    const config = useMemo(
        () => ({
            enabled,
            activateAfterLongPress: LONG_PRESS_MS,
            onActivate: (event) => {
                'worklet';
                // The finger may have crept a little while it was held still
                pan_start_x.value = event.translationX;
                pan_start_y.value = event.translationY;
                moved_x.value = 0;
                moved_y.value = 0;
                scheduleOnRN(pick_up, event.x, event.y);
            },
            onUpdate: (event) => {
                'worklet';
                moved_x.value = event.translationX - pan_start_x.value;
                moved_y.value = event.translationY - pan_start_y.value;
                scheduleOnRN(move, moved_x.value, moved_y.value);
            },
            onDeactivate: (event) => {
                'worklet';
                scheduleOnRN(drop, event.canceled);
            },
        }),
        [enabled, moved_x, moved_y, pan_start_x, pan_start_y, pick_up, move, drop],
    );

    return usePanGesture(config);
}

// The drag's state and its functions. `latest.current` holds the callbacks,
// and `set_dragging` shows the drag on screen.
function create_reorder({ latest, set_dragging, shared }) {
    // Each list's tiles' views, measured on screen to find the tile picked up:
    // { list: Map(key → view) }
    const slots = new Map();

    // Each list's grid: { list: { view, metrics } }, its view measured on
    // screen when one of its tiles is picked up, and its metrics as grid.js gives them
    const grids = new Map();

    // The screen the page is on, the page's ScrollView, how far it's
    // scrolled, its place on the screen and how tall its content is, and how
    // much of its top a room's name stuck there covers
    const page = { root: null, scroll_view: null, scroll_y: 0, viewport: { y: 0, height: 0 }, content_height: 0, covered_top: 0 };

    // The drag going on, null while there is none
    let drag = null;

    // A pick-up waiting for its measurements: letting go before they come cancels it
    let picking = null;

    let hover_timer = null;
    let push_timer = null;
    let scroll_frame = null;

    // A tile's view was drawn (`view`), or went (null)
    const set_slot_view = (list, key, view) => {
        if (!slots.has(list)) {
            slots.set(list, new Map());
        }

        if (view) {
            slots.get(list).set(key, view);
        } else {
            slots.get(list).delete(key);
        }
    };

    const grid_entry = (list) => {
        if (!grids.has(list)) {
            grids.set(list, { view: null, metrics: null });
        }

        return grids.get(list);
    };

    // A list's grid was drawn (`view`), or went (null)
    const set_grid_view = (list, view) => {
        if (view) {
            grid_entry(list).view = view;
        } else {
            grids.delete(list);
        }
    };

    const set_grid_metrics = (list, metrics) => {
        grid_entry(list).metrics = metrics;
    };

    // Shows the drag as it is now
    const publish = () =>
        set_dragging(
            drag && {
                list: drag.list,
                key: drag.key,
                layout: drag.layout,
                merge_target: drag.merge_target,
                held: drag.held,
            },
        );

    // The finger holds still at `x`, `y` on the screen: the tile under it is
    // picked up. Every tile is measured where it is on the screen, and the
    // smallest under the finger wins, so a tile in an open group beats the group.
    const pick_up = (x, y) => {
        const shown = [...slots].flatMap(([list, views]) => [...views].map(([key, view]) => ({ list, key, view })));

        if (drag || !page.root || !shown.length) {
            return;
        }

        // Under a room's name stuck at the top, only hidden tiles scroll by
        if (y < page.viewport.y + page.covered_top) {
            return;
        }

        const picked = {};
        const under = [];
        let waiting = shown.length;

        picking = picked;

        // Each tile answers once, measured or not
        const answered = () => {
            waiting -= 1;

            if (waiting === 0 && picking === picked) {
                pick_smallest(under, { x, y }, picked);
            }
        };

        shown.forEach((tile) => {
            tile.view.measureLayout(
                page.root,
                (slot_x, slot_y, width, height) => {
                    if (x >= slot_x && x <= slot_x + width && y >= slot_y && y <= slot_y + height) {
                        under.push({ ...tile, slot: { x: slot_x, y: slot_y, width, height } });
                    }

                    answered();
                },
                answered,
            );
        });
    };

    // Picks up the smallest of the tiles `under` the finger, once its list's
    // grid is measured, if the pick-up is still on (`picked`)
    const pick_smallest = (under, finger, picked) => {
        const [tile] = under.sort((a, b) => a.slot.width * a.slot.height - b.slot.width * b.slot.height);
        const grid = tile && grids.get(tile.list);

        if (!grid?.view || !grid.metrics || !latest.current.layout_of(tile.list)[tile.key]) {
            picking = null;
            return;
        }

        grid.view.measureLayout(
            page.root,
            (grid_x, grid_y) => {
                if (picking !== picked) {
                    return;
                }

                picking = null;
                lift();
                start({ ...tile, metrics: grid.metrics, origin: { x: grid_x, y: grid_y }, finger });
            },
            () => {
                picking = null;
            },
        );
    };

    // `slot` is where the held tile is on the screen, `origin` where its grid
    // is, and `finger` where the finger is
    const start = ({ list, key, slot, metrics, origin, finger }) => {
        const base = latest.current.layout_of(list);
        const others = Object.keys(base).filter((each) => each !== key);
        const offset_x = finger.x - slot.x;
        const offset_y = finger.y - slot.y;

        drag = {
            list,
            key,
            metrics,
            // The layout it was picked up from, and the one shown as it moves
            base,
            layout: base,
            size: { w: base[key].w, h: base[key].h },
            // Where it would land now, at most right under the others
            place: base[key],
            last_row: rows_of(others.map((each) => base[each])),
            // Where the finger started on the grid, and how far it has moved since
            start: { x: finger.x - origin.x, y: finger.y - origin.y },
            offset: { x: offset_x, y: offset_y },
            moved_by: { x: 0, y: 0 },
            scroll_start: page.scroll_y,
            moved: false,
            hovered: null,
            merge_target: null,
            // For the copy under the finger: where the finger started on the
            // screen, where it is in the tile, the tile's size, and its cells
            held: { finger_x: finger.x, finger_y: finger.y, offset_x, offset_y, width: slot.width, height: slot.height, place: base[key] },
        };

        publish();
        scroll_frame = requestAnimationFrame(scroll_near_edges);
    };

    // The finger has moved by `x`, `y` since it picked the tile up
    const move = (x, y) => {
        if (!drag) {
            return;
        }

        drag.moved_by = { x, y };

        if (Math.hypot(x, y) > MOVE_THRESHOLD) {
            drag.moved = true;
        }

        follow();
    };

    // What the finger is over now: the middle of a tile to drop into, or cells to move to
    const follow = () => {
        if (!drag.moved) {
            return;
        }

        const x = drag.start.x + drag.moved_by.x;
        const y = drag.start.y + drag.moved_by.y + (page.scroll_y - drag.scroll_start);
        const target = tile_at(drag.layout, drag.metrics, x, y, drag.key);

        if (target && latest.current.can_merge(drag.list, drag.key, target) && in_middle(place_rect(drag.layout[target], drag.metrics), x, y)) {
            // Those that were about to make room stay, until it leaves the middle
            clearTimeout(push_timer);
            drag.place = drag.layout[drag.key];
            hover(target);
            return;
        }

        hover(null);

        const place = nearest_place(x - drag.offset.x, y - drag.offset.y, drag.size, drag.metrics, drag.last_row);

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

    // The layout shown while the tile moves: the others are felt as they make room or go back
    const show = (layout) => {
        if (!drag) {
            return;
        }

        const others_moved = Object.keys(layout).some((key) => key !== drag.key && layout[key].y !== drag.layout[key].y);

        drag.layout = layout;

        if (others_moved) {
            tick();
        }

        publish();
    };

    // The tile held over, which becomes the merge target after a moment
    const hover = (key) => {
        if (key === drag.hovered) {
            return;
        }

        clearTimeout(hover_timer);
        drag.hovered = key;

        if (drag.merge_target) {
            drag.merge_target = null;
            publish();
        }

        if (key) {
            hover_timer = setTimeout(() => {
                if (drag?.hovered === key) {
                    // Letting go now drops the tile into this one
                    tick();
                    drag.merge_target = key;
                    publish();
                }
            }, MERGE_DELAY);
        }
    };

    // Scrolls the page while the tile is held near its top or bottom edge
    const scroll_near_edges = () => {
        if (!drag) {
            return;
        }

        const finger_y = drag.held.finger_y + drag.moved_by.y;
        const top = page.viewport.y + page.covered_top + EDGE;
        const bottom = page.viewport.y + page.viewport.height - EDGE;
        let speed = 0;

        if (finger_y < top) {
            speed = -Math.min(1, (top - finger_y) / EDGE) * MAX_SCROLL_SPEED;
        } else if (finger_y > bottom) {
            speed = Math.min(1, (finger_y - bottom) / EDGE) * MAX_SCROLL_SPEED;
        }

        if (speed && drag.moved && scroll_by(speed)) {
            follow();
        }

        scroll_frame = requestAnimationFrame(scroll_near_edges);
    };

    // Whether the page could scroll that far
    const scroll_by = (distance) => {
        const end = Math.max(0, page.content_height - page.viewport.height);
        const y = Math.min(end, Math.max(0, page.scroll_y + distance));

        if (y === page.scroll_y) {
            return false;
        }

        page.scroll_y = y;
        page.scroll_view?.scrollTo({ y, animated: false });

        return true;
    };

    // The finger let go. `canceled` when the phone took the touch away.
    const drop = (canceled) => {
        picking = null;

        const ended = drag;

        if (!ended) {
            return;
        }

        stop();

        if (canceled) {
            return;
        }

        if (!ended.moved) {
            latest.current.on_hold(ended.list, ended.key);
            return;
        }

        if (ended.merge_target) {
            tap();
            latest.current.on_merge(ended.list, ended.key, ended.merge_target);
            return;
        }

        // Where it was let go, even if the others hadn't made room yet
        const layout = put_at(ended.base, ended.key, ended.place);

        if (!same_layout(layout, ended.base)) {
            tap();
            latest.current.on_drop(ended.list, layout);
        }
    };

    const stop = () => {
        clearTimeout(hover_timer);
        clearTimeout(push_timer);
        cancelAnimationFrame(scroll_frame);
        drag = null;
        publish();
    };

    // When the page goes
    const cancel = () => {
        picking = null;
        clearTimeout(hover_timer);
        clearTimeout(push_timer);
        cancelAnimationFrame(scroll_frame);
        drag = null;
    };

    return {
        ...shared,
        pick_up,
        move,
        drop,
        cancel,
        set_slot_view,
        set_grid_view,
        set_grid_metrics,

        // The page's views and events
        set_root: (view) => {
            page.root = view;
        },
        set_scroll_view: (view) => {
            page.scroll_view = view;
        },
        // While a tile is dragged only the drag scrolls the page, and knows how far
        on_scroll: (event) => {
            if (!drag) {
                page.scroll_y = event.nativeEvent.contentOffset.y;
            }
        },
        on_viewport_layout: (event) => {
            const { y, height } = event.nativeEvent.layout;

            page.viewport = { y, height };
        },
        on_content_size: (width, height) => {
            page.content_height = height;
        },
        // How tall a room's name stuck at the top of the page is, 0 with none
        set_covered_top: (height) => {
            page.covered_top = height;
        },
    };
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
