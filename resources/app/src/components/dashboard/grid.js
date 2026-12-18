// How big the dashboard's grids are on screen (the website's .tile-grid). Each
// is four cells wide (lib/tile_layout.js), and a tile two by two is as big as
// a tile was when two were in a row: 112 tall on phones.
import { COLUMNS } from '@/lib/tile_layout';

// Screens narrower than this are phones
export const PHONE_WIDTH = 600;

// The page's margin at either side
export const PAGE_PADDING = 16;

// The roundness of a tile's corners
export const TILE_RADIUS = 28;

// How tall a tile two cells tall is
const TWO_ROWS = 112;

// The widest a grid gets, on tablets, so its tiles don't stretch
const MAX_WIDTH = 720;

// { width, column_width, row_height, gap } of a grid that has `width` to fill,
// on a screen `window_width` wide
export function grid_metrics(width, window_width) {
    const gap = window_width < PHONE_WIDTH ? 12 : 16;
    const grid_width = Math.min(width, MAX_WIDTH);

    return {
        width: grid_width,
        column_width: (grid_width - gap * (COLUMNS - 1)) / COLUMNS,
        row_height: (TWO_ROWS - gap) / 2,
        gap,
    };
}
