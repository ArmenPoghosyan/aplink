<script setup>
// One of a block's outputs: a row with its name and when it fires, and the
// handle to wire from on the block's right edge
import { Handle, Position } from '@vue-flow/core';

defineProps({
    // The handle's id: "out" for Then, "else" for Else
    handle: {
        type: String,
        required: true,
    },
    name: {
        type: String,
        required: true,
    },
    // When it fires, e.g. "turns true"
    when: {
        type: String,
        default: '',
    },
});
</script>

<template>
    <div class="block-output">
        <span v-if="when" class="block-output__when">{{ when }}</span>
        <span class="block-output__name">{{ name }}</span>
        <Handle :id="handle" type="source" :position="Position.Right" />
    </div>
</template>

<style scoped>
.block-output {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    min-height: 36px;
    padding: 0 20px 0 16px;
    font-size: 14px;
}

.block-output__when {
    font-size: 12px;
    color: var(--md-on-surface-variant);
}

.block-output__name {
    font-weight: 500;
}
</style>
