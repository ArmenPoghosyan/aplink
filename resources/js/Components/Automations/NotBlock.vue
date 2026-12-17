<script setup>
// A NOT on an automation's board: its output is on while what's wired into it
// is off, and off while it's on. Into it goes another block's output (a
// condition's Then, an AND, an OR) or a device's on or off.
import { Handle, Position } from '@vue-flow/core';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';

defineOptions({ inheritAttrs: false });

defineProps({
    id: {
        type: String,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <BlockCard :id="id" title="NOT" subtitle="The opposite" icon="sym_r_block" tone="violet" :selected="selected">
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="not">On while what's wired into it is off: an output, or a device's on or off.</div>

        <BlockOutput handle="out" name="Then" when="turns on" />
    </BlockCard>
</template>

<style scoped>
.not {
    padding: 4px 16px 8px;
    font-size: 13px;
    line-height: 1.45;
    color: var(--md-on-surface-variant);
}
</style>
