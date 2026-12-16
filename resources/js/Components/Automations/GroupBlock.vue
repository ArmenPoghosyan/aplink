<script setup>
// A group on an automation's board: a big outline with a title and a
// description around other blocks. It's grabbed by its header, and moving it
// moves the blocks inside it too (the board does that). Its right and bottom
// edges and its corner resize it. The middle lets clicks through, so the wires
// and blocks inside it, and the board under it, work as without it.
import { inject } from 'vue';
import { useVueFlow } from '@vue-flow/core';
import { GRID } from '@/composables/use_automations';

const props = defineProps({
    // The block's id on the board
    id: {
        type: String,
        required: true,
    },
    // { title, description, width, height }
    data: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

// Not smaller than its header with a line of description
const MIN_WIDTH = 240;
const MIN_HEIGHT = 144;

const editable = inject('editable');
const snap = inject('snap');

const { removeNodes, updateNodeData, viewport } = useVueFlow();

const set = (changes) => updateNodeData(props.id, changes);

const fit = (value, min) => {
    const size = snap.value ? Math.round(value / GRID) * GRID : Math.round(value);

    return Math.max(min, size);
};

// Dragging an edge: the pointer's way on screen, at the board's zoom, is
// how much bigger or smaller the group gets
function resize(event, { width = false, height = false }) {
    const handle = event.currentTarget;
    const from = { x: event.clientX, y: event.clientY, width: props.data.width, height: props.data.height };

    handle.setPointerCapture(event.pointerId);

    const move = (moved) => {
        const zoom = viewport.value.zoom;

        set({
            width: width ? fit(from.width + (moved.clientX - from.x) / zoom, MIN_WIDTH) : from.width,
            height: height ? fit(from.height + (moved.clientY - from.y) / zoom, MIN_HEIGHT) : from.height,
        });
    };

    const stop = () => {
        handle.removeEventListener('pointermove', move);
        handle.removeEventListener('pointerup', stop);
        handle.removeEventListener('pointercancel', stop);
    };

    handle.addEventListener('pointermove', move);
    handle.addEventListener('pointerup', stop);
    handle.addEventListener('pointercancel', stop);
}
</script>

<template>
    <div
        class="group-block tone-slate"
        :class="{ 'group-block--selected': selected }"
        :style="{ width: `${data.width}px`, height: `${data.height}px` }"
    >
        <div class="group-block__header">
            <q-icon v-if="editable" name="sym_r_drag_indicator" size="20px" class="group-block__grip" />

            <div class="group-block__text">
                <template v-if="editable">
                    <q-input
                        :model-value="data.title"
                        class="group-block__title nodrag"
                        borderless
                        dense
                        maxlength="255"
                        placeholder="Group title"
                        aria-label="Group title"
                        @update:model-value="(title) => set({ title })"
                    />
                    <q-input
                        :model-value="data.description"
                        class="group-block__description nodrag"
                        type="textarea"
                        autogrow
                        borderless
                        dense
                        maxlength="2000"
                        placeholder="Add a description"
                        aria-label="Group description"
                        @update:model-value="(description) => set({ description })"
                    />
                </template>

                <template v-else>
                    <div class="group-block__title-text">{{ data.title || 'Group' }}</div>
                    <div v-if="data.description" class="group-block__description-text">{{ data.description }}</div>
                </template>
            </div>

            <q-btn
                v-if="editable"
                flat
                round
                dense
                size="sm"
                icon="sym_r_close"
                class="nodrag"
                aria-label="Remove the group, keep its blocks"
                @click="removeNodes(props.id)"
            >
                <q-tooltip>Remove the group, keep its blocks</q-tooltip>
            </q-btn>
        </div>

        <template v-if="editable">
            <div class="group-block__resize group-block__resize--right nodrag" @pointerdown.stop="resize($event, { width: true })" />
            <div class="group-block__resize group-block__resize--bottom nodrag" @pointerdown.stop="resize($event, { height: true })" />
            <div
                class="group-block__resize group-block__resize--corner nodrag"
                @pointerdown.stop="resize($event, { width: true, height: true })"
            />
        </template>
    </div>
</template>

<style scoped>
.group-block {
    position: relative;
    border: 2px dashed color-mix(in srgb, var(--tone-solid) 45%, transparent);
    border-radius: 32px;
    background: color-mix(in srgb, var(--tone-container) 30%, transparent);
    color: var(--md-on-surface);
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.group-block--selected {
    border-style: solid;
    border-color: var(--tone-solid);
    background: color-mix(in srgb, var(--tone-container) 45%, transparent);
}

/* Only the header and the edges take the pointer, the rest lets it through */
.group-block__header,
.group-block__resize {
    pointer-events: all;
}

.group-block__header {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 14px 12px 8px 14px;
    cursor: grab;
}

.group-block__grip {
    flex: none;
    margin-top: 6px;
    color: var(--md-on-surface-variant);
}

.group-block__text {
    flex: 1;
    min-width: 0;
}

.group-block__title :deep(input),
.group-block__title-text {
    font-size: 20px;
    font-weight: 500;
    line-height: 1.3;
    color: var(--md-on-surface);
}

.group-block__description :deep(textarea),
.group-block__description-text {
    font-size: 14px;
    line-height: 1.45;
    color: var(--md-on-surface-variant);
}

.group-block__title-text {
    padding: 4px 0;
}

.group-block__description-text {
    white-space: pre-line;
}

.group-block__title,
.group-block__description {
    cursor: text;
}

/* Resize handles: the right and bottom edges, and the corner they meet at */
.group-block__resize {
    position: absolute;
}

.group-block__resize--right {
    top: 24px;
    right: -6px;
    bottom: 24px;
    width: 12px;
    cursor: ew-resize;
}

.group-block__resize--bottom {
    right: 24px;
    bottom: -6px;
    left: 24px;
    height: 12px;
    cursor: ns-resize;
}

.group-block__resize--corner {
    right: -6px;
    bottom: -6px;
    width: 32px;
    height: 32px;
    border-right: 4px solid transparent;
    border-bottom: 4px solid transparent;
    border-bottom-right-radius: 32px;
    cursor: nwse-resize;
    transition: border-color 0.15s ease;
}

.group-block:hover .group-block__resize--corner,
.group-block--selected .group-block__resize--corner {
    border-color: var(--tone-solid);
}
</style>
