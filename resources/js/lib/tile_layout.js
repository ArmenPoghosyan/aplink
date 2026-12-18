// Where the dashboard's tiles are on their grid: a room's, or an open group's.
// Every grid is four cells wide, and a tile takes w × h of its cells, two by
// two unless it was resized. A tile stays where it was put (its `place`,
// saved for everyone in the home), holes and all, like icons on a phone's home
// screen. One not put anywhere on its grid yet goes, two by two and in its
// order, into the first free place. Moved onto others, a tile pushes them down
// out of its way.
//
// The phone app has the same file (resources/app/src/lib/tile_layout.js), so
// that both lay a home out alike: a change here goes there too.
//
// A place is { x, y, w, h } in cells from the grid's top left, and a layout
// { uuid: place } for each of a grid's tiles. A grid is named by the uuid of
// its room or group, null for that of what's in no room.

export const COLUMNS = 4;
export const MAX_HEIGHT = 4;

// A tile never moved or resized
export const DEFAULT_SIZE = { w: 2, h: 2 };

// Whether two places share a cell
export const overlaps = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;

// How many rows the places take, holes included
export const rows_of = (places) => Math.max(0, ...places.map((place) => place.y + place.h));

const same_place = (a, b) => a.x === b.x && a.y === b.y && a.w === b.w && a.h === b.h;

// Whether the two layouts put every tile in the same place
export const same_layout = (a, b) =>
    Object.keys(a).length === Object.keys(b).length && Object.keys(a).every((uuid) => b[uuid] && same_place(a[uuid], b[uuid]));

// The first place w × h big that none of the `taken` places overlaps, row by row from the top
export function first_free(taken, w, h) {
    for (let y = 0; ; y += 1) {
        for (let x = 0; x + w <= COLUMNS; x += 1) {
            const place = { x, y, w, h };

            if (!taken.some((other) => overlaps(other, place))) {
                return place;
            }
        }
    }
}

// A tile's saved `place`, if it was put on this `grid` and fits on it
function saved_place(place, grid) {
    if (!place || (place.grid ?? null) !== grid) {
        return null;
    }

    const { x, y, w, h } = place;
    const whole = [x, y, w, h].every(Number.isInteger);

    return whole && x >= 0 && y >= 0 && w >= 1 && h >= 1 && h <= MAX_HEIGHT && x + w <= COLUMNS ? { x, y, w, h } : null;
}

// The layout of the `tiles` of a `grid`, in their order. Those put on it go
// where they were put, from the top. One whose place another has taken, as
// when two people moved tiles at once, goes into the first free place its
// size; then those never put there, two by two.
export function lay_out(tiles, grid) {
    const layout = {};
    const taken = [];

    const put = (uuid, place) => {
        layout[uuid] = place;
        taken.push(place);
    };

    const placed = tiles
        .map((tile) => ({ uuid: tile.uuid, place: saved_place(tile.place, grid) }))
        .filter((tile) => tile.place)
        .sort((a, b) => a.place.y - b.place.y || a.place.x - b.place.x);

    for (const { uuid, place } of placed) {
        put(uuid, taken.some((other) => overlaps(other, place)) ? first_free(taken, place.w, place.h) : place);
    }

    for (const tile of tiles) {
        if (!(tile.uuid in layout)) {
            put(tile.uuid, first_free(taken, DEFAULT_SIZE.w, DEFAULT_SIZE.h));
        }
    }

    return layout;
}

// The layout with the tile `uuid` at `place`, and those in its way pushed down
// just below it, then those they land on in turn. The others stay put.
export function put_at(layout, uuid, place) {
    const moved = { [uuid]: place };
    const settled = [place];

    const others = Object.entries(layout)
        .filter(([key]) => key !== uuid)
        .sort(([, a], [, b]) => a.y - b.y || a.x - b.x);

    for (const [key, other] of others) {
        let next = other;
        let blocker;

        while ((blocker = settled.find((each) => overlaps(each, next)))) {
            next = { ...next, y: blocker.y + blocker.h };
        }

        moved[key] = next;
        settled.push(next);
    }

    return moved;
}

// The layout with the tile `uuid` made w × h big where it is, moved left as
// far as it has to be to stay on the grid
export function resize(layout, uuid, w, h) {
    const { x, y } = layout[uuid];

    return put_at(layout, uuid, { x: Math.min(x, COLUMNS - w), y, w, h });
}

// The first row at or after `row` that no tile crosses, where something as
// wide as the grid, like an open group, fits in without cutting a tile in two
export function clear_row(layout, row) {
    const places = Object.values(layout);
    let cut = row;
    let crossing;

    while ((crossing = places.find((place) => place.y < cut && place.y + place.h > cut))) {
        cut = crossing.y + crossing.h;
    }

    return cut;
}

// The layout as the server takes it: [{ uuid, grid, x, y, w, h }]
export const layout_tiles = (layout, grid) => Object.entries(layout).map(([uuid, place]) => ({ uuid, grid, ...place }));

// Where a place is on a grid, in pixels from its top left. `metrics` is
// { column_width, row_height, gap }: a cell's size and the space between cells.
export function place_rect(place, { column_width, row_height, gap }) {
    return {
        x: place.x * (column_width + gap),
        y: place.y * (row_height + gap),
        width: place.w * column_width + (place.w - 1) * gap,
        height: place.h * row_height + (place.h - 1) * gap,
    };
}

// The place nearest to a tile `size` big whose top left is at `x`, `y` in
// pixels, on the grid and no lower than `last_row`
export function nearest_place(x, y, size, { column_width, row_height, gap }, last_row) {
    const column = Math.round(x / (column_width + gap));
    const row = Math.round(y / (row_height + gap));

    return {
        x: Math.min(COLUMNS - size.w, Math.max(0, column)),
        y: Math.min(last_row, Math.max(0, row)),
        w: size.w,
        h: size.h,
    };
}

// Whether `x`, `y` is in the middle of a rectangle, half as wide and tall as
// it: where a tile held over another is dropped into it
export const in_middle = (rect, x, y) =>
    x >= rect.x + rect.width / 4 && x <= rect.x + (rect.width * 3) / 4 && y >= rect.y + rect.height / 4 && y <= rect.y + (rect.height * 3) / 4;
