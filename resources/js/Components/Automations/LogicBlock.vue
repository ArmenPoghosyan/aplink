<script setup>
// An AND or an OR block on an automation's board. Into it go other blocks'
// outputs (a Condition's Then or Else, a Switch's case, a NOT...), each on or
// off. An AND's Then is on while all of them are, an OR's while any of them is;
// otherwise its Else is. The moment one of them turns on, what's wired from it
// runs. With a block firing into it (an Every, a Set State, a Sleep, a Loop) it
// checks only when that one fires instead.
import { computed } from 'vue';
import { Handle, Position, useNodeConnections, useVueFlow } from '@vue-flow/core';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import { DECIDING, FIRING } from '@/composables/use_automations';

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

const wired_from = (types) => inputs.value.filter((input) => types.includes(findNode(input.source)?.type));

// The outputs wired in, each on or off, and whether a block fires into it
const outputs = computed(() => wired_from(DECIDING));
const checks_when_fired = computed(() => wired_from(FIRING).length > 0);

const rule = computed(() => {
    const count = outputs.value.length;

    if (!count) {
        return "Wire outputs into it, like a Condition's Then or Else. Each counts while it's on.";
    }

    let which = 'the one wired in is';

    if (count > 1) {
        which = is_and.value ? `all ${count} wired in are` : `any of the ${count} wired in is`;
    }

    return checks_when_fired.value ? `Checks whether ${which} on each time a block fires into it.` : `Then while ${which} on.`;
});
</script>

<template>
    <BlockCard
        :id="id"
        :title="is_and ? 'AND' : 'OR'"
        :subtitle="is_and ? 'All are on' : 'Any is on'"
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
