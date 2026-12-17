<script setup>
// An AND or an OR block on an automation's board. An AND is true while all
// that's wired into it is true, an OR while any of it is; wired from a block's
// Else, that block counts as its opposite. The moment it turns true its Then
// fires, the moment it turns false its Else. With a block firing into it (an
// Every, a Set State or a Sleep) it checks only when that one fires instead:
// Then if it's true at that moment, Else if not.
import { computed } from 'vue';
import { Handle, Position, useNodeConnections, useVueFlow } from '@vue-flow/core';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import { TRUTH_BLOCKS } from '@/composables/use_automations';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // "and" or "or"
    type: {
        type: String,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const { findNode } = useVueFlow();

const is_and = computed(() => props.type === 'and');

const inputs = useNodeConnections({ handleType: 'target', handleId: 'in' });

// The blocks wired in that are true or false, and whether others fire into it
const truths = computed(() => inputs.value.filter((input) => TRUTH_BLOCKS.includes(findNode(input.source)?.type)));
const checks_when_fired = computed(() => inputs.value.length > truths.value.length);

const rule = computed(() => {
    const count = truths.value.length;

    if (!count) {
        return 'Wire conditions into it. From a Then output a condition counts as it is, from Else as the opposite.';
    }

    let which = 'the one wired in is';

    if (count > 1) {
        which = is_and.value ? `all ${count} wired in are` : `any of the ${count} wired in is`;
    }

    return checks_when_fired.value ? `Checks whether ${which} true each time a block fires into it.` : `True while ${which} true.`;
});
</script>

<template>
    <BlockCard
        :id="id"
        :title="is_and ? 'AND' : 'OR'"
        :subtitle="is_and ? 'All are true' : 'Any is true'"
        :icon="is_and ? 'sym_r_join_inner' : 'sym_r_join_full'"
        tone="violet"
        :selected="selected"
    >
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="logic">{{ rule }}</div>

        <BlockOutput handle="out" name="Then" :when="checks_when_fired ? 'is true' : 'turns true'" />
        <BlockOutput handle="else" name="Else" :when="checks_when_fired ? 'is false' : 'turns false'" />
    </BlockCard>
</template>

<style scoped>
.logic {
    padding: 4px 16px 8px;
    font-size: 13px;
    line-height: 1.45;
    color: var(--md-on-surface-variant);
}
</style>
