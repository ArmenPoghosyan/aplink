<script setup>
// How big a tile is on its grid (lib/tile_layout.js), for those who arrange
// the home: they hold the tile still and let go, without moving it (the app's
// TileSizeDialog.js). Cells laid out as the grid's show its size, and clicking
// one makes the tile that many cells wide and tall at once (`size`), for
// everyone in the home. A device's controls open from here (`open-device`), as
// holding its tile doesn't open them for them.
//
// Open while `tile` is given, `place` ({ w, h }) cells big; it keeps them
// while it fades out. `close` asks the page to close it.
import { ref, watch } from 'vue';
import { COLUMNS, MAX_HEIGHT } from '@/lib/tile_layout';

const props = defineProps({
    tile: {
        type: Object,
        default: null,
    },
    place: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['size', 'open-device', 'close']);

const COLUMN_INDEXES = [...Array(COLUMNS).keys()];
const ROW_INDEXES = [...Array(MAX_HEIGHT).keys()];

// The tile last shown, and its size, for while it closes
const shown = ref({ tile: null, place: null });

watch(
    () => [props.tile, props.place],
    ([tile, place]) => {
        if (tile && place) {
            shown.value = { tile, place };
        }
    },
    { immediate: true },
);

const is_device = (tile) => Boolean(tile && !tile.is_scene && !tile.is_group);

const inside = (column, row) => column < shown.value.place.w && row < shown.value.place.h;
const chosen = (column, row) => column === shown.value.place.w - 1 && row === shown.value.place.h - 1;

const open_device = () => {
    emit('close');
    emit('open-device', shown.value.tile);
};
</script>

<template>
    <q-dialog :model-value="Boolean(tile && place)" @update:model-value="(open) => !open && emit('close')">
        <q-card v-if="shown.tile" class="size-dialog">
            <div class="md-title ellipsis">{{ shown.tile.name }}</div>

            <div class="size-dialog__cells" role="radiogroup" aria-label="Tile size">
                <template v-for="row in ROW_INDEXES" :key="row">
                    <button
                        v-for="column in COLUMN_INDEXES"
                        :key="column"
                        type="button"
                        role="radio"
                        class="size-dialog__cell"
                        :class="{ 'size-dialog__cell--inside': inside(column, row), 'size-dialog__cell--chosen': chosen(column, row) }"
                        :aria-checked="chosen(column, row)"
                        :aria-label="`${column + 1} wide, ${row + 1} tall`"
                        @click="emit('size', column + 1, row + 1)"
                    />
                </template>
            </div>

            <div class="size-dialog__size">{{ shown.place.w }} × {{ shown.place.h }}</div>
            <div class="text-body2 text-muted text-center">Click a cell to make the tile that many cells wide and tall.</div>

            <div class="size-dialog__actions">
                <q-btn v-if="is_device(shown.tile)" flat no-caps color="primary" label="Open controls" @click="open_device" />
                <q-btn flat no-caps color="primary" label="Done" @click="emit('close')" />
            </div>
        </q-card>
    </q-dialog>
</template>

<style scoped>
.size-dialog {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    width: 340px;
    max-width: 100%;
    padding: 24px 24px 16px;
    border-radius: 28px;
}

.size-dialog .md-title {
    align-self: stretch;
    margin-bottom: 16px;
}

/* Laid out as the dashboard's grids, four cells wide */
.size-dialog__cells {
    display: grid;
    grid-template-columns: repeat(4, 44px);
    grid-auto-rows: 44px;
    gap: 6px;
    margin-bottom: 16px;
}

.size-dialog__cell {
    border: 2px solid transparent;
    border-radius: 10px;
    background: var(--md-surface-container-highest);
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.size-dialog__cell:hover {
    background: color-mix(in srgb, var(--md-primary) 24%, var(--md-surface-container-highest));
}

.size-dialog__cell:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.size-dialog__cell--inside,
.size-dialog__cell--inside:hover {
    background: var(--md-primary-container);
}

.size-dialog__cell--chosen {
    border-color: var(--md-primary);
}

.size-dialog__size {
    font-size: 16px;
    font-weight: 500;
}

.size-dialog__actions {
    display: flex;
    justify-content: flex-end;
    align-self: stretch;
    gap: 8px;
    margin-top: 16px;
}
</style>
