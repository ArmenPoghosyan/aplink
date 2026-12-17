<script setup>
// A wire between two blocks of an automation's board. Picked, it shows a
// button in its middle that removes it, which works with a finger too. The
// moment the automation goes along it, it lights up.
import { computed, inject } from 'vue';
import { BaseEdge, EdgeLabelRenderer, getBezierPath, useVueFlow } from '@vue-flow/core';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // The block it comes out of, and which of its outputs
    source: {
        type: String,
        required: true,
    },
    sourceHandleId: {
        type: String,
        default: null,
    },
    sourceX: {
        type: Number,
        required: true,
    },
    sourceY: {
        type: Number,
        required: true,
    },
    targetX: {
        type: Number,
        required: true,
    },
    targetY: {
        type: Number,
        required: true,
    },
    sourcePosition: {
        type: String,
        required: true,
    },
    targetPosition: {
        type: String,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const editable = inject('editable');
const activity = inject('activity');
const { removeEdges } = useVueFlow();

const lit = computed(() => activity.is_lit(`${props.source}.${props.sourceHandleId}`));

// [path, middle x, middle y]
const path = computed(() => getBezierPath(props));
</script>

<template>
    <BaseEdge :id="id" :path="path[0]" :class="{ 'board-wire--lit': lit }" />

    <EdgeLabelRenderer v-if="selected && editable">
        <button
            type="button"
            class="board-wire__remove nodrag nopan"
            :style="{ transform: `translate(-50%, -50%) translate(${path[1]}px, ${path[2]}px)` }"
            aria-label="Remove wire"
            @click="removeEdges(id)"
        >
            <q-icon name="sym_r_close" size="18px" />
        </button>
    </EdgeLabelRenderer>
</template>

<style scoped>
.board-wire__remove {
    position: absolute;
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 50%;
    background: var(--md-inverse-surface);
    color: var(--md-inverse-on-surface);
    box-shadow: 0 2px 8px rgb(0 0 0 / 0.2);
    cursor: pointer;
    pointer-events: all;
}

.board-wire__remove:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}
</style>
