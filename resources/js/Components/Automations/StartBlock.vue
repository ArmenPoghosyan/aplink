<script setup>
// A Start block on an automation's board: it fires each time the automation is
// run by hand, with Run now, so a board can also be a job done on request.
// Scenes have none: setting one sets off its blocks that nothing is wired into.
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';

defineOptions({ inheritAttrs: false });

defineProps({
    id: {
        type: String,
        required: true,
    },
    data: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <BlockCard
        :id="id"
        title="Start"
        subtitle="When run by hand"
        icon="sym_r_play_arrow"
        tone="green"
        :selected="selected"
    >
        <div class="start__note">
            Fires each time Run now is pressed.
        </div>

        <BlockOutput handle="out" name="Then" when="each time" />
    </BlockCard>
</template>

<style scoped>
.start__note {
    padding: 4px 16px 8px;
    font-size: 12px;
    color: var(--md-on-surface-variant);
}
</style>
