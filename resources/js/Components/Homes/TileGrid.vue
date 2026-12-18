<script setup>
// A list of tiles on its grid, four cells wide (lib/tile_layout.js, the app's
// TileGrid.js): a room's, or an open group's. Each tile is where its place in
// `layout` puts it, as big as it says, and slides to a new place. An open
// group's panel, as wide as the grid, opens under its tile's rows, below any
// tile beside them, on a row of its own that pushes what's under it down.
//
// While one of its tiles is moved (`held`), its place shows where it would
// land, and a tile held over long enough to drop it into (`merge_target`) is
// outlined; the page closes the grid's groups meanwhile (`open_groups`). The
// page draws each tile in the #tile slot and each open group's panel in the
// #panel slot.
import { computed } from 'vue';
import { clear_row, rows_of } from '@/lib/tile_layout';

const props = defineProps({
    // Its name for moving tiles around (use_reorder.js)
    list: {
        type: String,
        required: true,
    },
    tiles: {
        type: Array,
        required: true,
    },
    layout: {
        type: Object,
        required: true,
    },
    open_groups: {
        type: Object,
        default: () => ({}),
    },
    held: {
        type: String,
        default: null,
    },
    merge_target: {
        type: String,
        default: null,
    },
});

// A tile that came while one was being moved waits until it's let go
const placed = computed(() => props.tiles.filter((tile) => props.layout[tile.uuid]));

// Each open group's panel, under its tile's rows, top to bottom, then left to right
const panels = computed(() =>
    placed.value
        .filter((tile) => tile.is_group && props.open_groups[tile.uuid])
        .map((group) => {
            const place = props.layout[group.uuid];

            return { group, row: clear_row(props.layout, place.y + place.h), x: place.x };
        })
        .sort((a, b) => a.row - b.row || a.x - b.x),
);

// The grid's rows: a cell's height for each row of cells, and before the
// cells of a row, as tall as it is, each panel that opens there
const rows_template = computed(() => {
    const rows = rows_of(Object.values(props.layout));
    const tracks = [];

    for (let row = 0; row <= rows; row += 1) {
        panels.value.filter((panel) => panel.row === row).forEach(() => tracks.push('auto'));

        if (row < rows) {
            tracks.push('var(--tile-row)');
        }
    }

    return tracks.join(' ');
});

// The grid line a row of cells starts at, after the panels opened at or above it
const row_line = (row) => row + 1 + panels.value.filter((panel) => panel.row <= row).length;

const slot_style = (tile) => {
    const place = props.layout[tile.uuid];

    return {
        gridColumn: `${place.x + 1} / span ${place.w}`,
        gridRow: `${row_line(place.y)} / span ${place.h}`,
    };
};

// After the rows of cells above it and the panels before it
const panel_style = (index) => ({ gridRow: panels.value[index].row + 1 + index });
</script>

<template>
    <TransitionGroup tag="div" name="tile" class="tile-grid" :style="{ gridTemplateRows: rows_template }" :data-reorder-list="list">
        <div
            v-for="tile in placed"
            :key="tile.uuid"
            class="tile-slot"
            :class="{ 'tile-slot--held': held === tile.uuid, 'tile-slot--target': merge_target === tile.uuid }"
            :style="slot_style(tile)"
            :data-reorder-key="tile.uuid"
        >
            <slot name="tile" :tile="tile" />
        </div>

        <div v-for="(panel, index) in panels" :key="`panel-${panel.group.uuid}`" class="tile-panel" :style="panel_style(index)">
            <slot name="panel" :group="panel.group" />
        </div>
    </TransitionGroup>
</template>

<style scoped>
/* Four cells wide, a tile two by two as tall as a tile was when two were in a row on phones */
.tile-grid {
    --tile-row: 50px;
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}

@media (min-width: 600px) {
    .tile-grid {
        --tile-row: 48px;
        gap: 16px;
    }
}

/* Each tile fills its place, and shows as much as fits (DeviceTile's @container) */
.tile-slot {
    container: tile / size;
    min-width: 0;
    border-radius: 36px;
}

.tile-slot > :deep(*) {
    height: 100%;
}

.tile-panel {
    grid-column: 1 / -1;
    min-width: 0;
}

/* Moving tiles: the others slide out of the way of the held one, whose
   place shows where it would land until it's let go */
.tile-move {
    transition: transform 0.25s cubic-bezier(0.2, 0, 0, 1);
}

.tile-slot--held {
    background: var(--md-surface-container-high);
}

.tile-slot--held > :deep(*) {
    visibility: hidden;
}

/* Held over for a moment: letting go drops the moved tile into it */
.tile-slot--target {
    outline: 3px solid var(--md-primary);
    outline-offset: 3px;
    transform: scale(0.96);
    transition: transform 0.2s cubic-bezier(0.2, 0, 0, 1);
}

@media (max-width: 599.98px) {
    .tile-slot {
        border-radius: 28px;
    }
}
</style>
