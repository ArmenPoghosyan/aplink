<script setup>
// A condition on an automation's board: a device's state is compared with a
// value. The state is the one wired into it, or else the one the block before
// it compares, passed along: so from one condition's Else into another is
// "else if". Wired after another block's output, it counts only while that
// output is on. The moment it holds its Then output turns on, the moment it
// doesn't its Else. With a block firing into it (an Every, a Set State, a
// Sleep, a Loop) it checks only when that one fires instead.
import { inject } from 'vue';
import { Handle, Position, useVueFlow } from '@vue-flow/core';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import Comparison from '@/Components/Automations/Comparison.vue';
import { on_new_state, restarted, use_compared_state } from '@/composables/use_automations';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { operator, value }
    data: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const editable = inject('editable');
const { updateNodeData } = useVueFlow();

const { device, ability, is_passed, fired_only } = use_compared_state(props.id);

const set = (changes) => updateNodeData(props.id, changes);

on_new_state(ability, () => set(restarted(props.data, ability.value)));
</script>

<template>
    <BlockCard
        :id="id"
        title="Condition"
        :subtitle="ability ? `${device.name} · ${ability.control.label}` : 'Wire a state in'"
        icon="sym_r_rule"
        tone="violet"
        :selected="selected"
    >
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="condition">
            <Comparison
                :device="device"
                :ability="ability"
                :is-passed="is_passed"
                :operator="data.operator"
                :value="data.value"
                :disabled="!editable"
                @update="set"
            />

            <div v-if="fired_only" class="condition__note">Checks each time a block fires into it.</div>
        </div>

        <!-- "out" is Then's id since before Else -->
        <BlockOutput handle="out" name="Then" :when="fired_only ? 'is true' : 'turns true'" />
        <BlockOutput handle="else" name="Else" :when="fired_only ? 'is false' : 'turns false'" />
    </BlockCard>
</template>

<style scoped>
.condition {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 4px 16px 8px;
}

.condition__note {
    font-size: 13px;
    color: var(--md-on-surface-variant);
}
</style>
