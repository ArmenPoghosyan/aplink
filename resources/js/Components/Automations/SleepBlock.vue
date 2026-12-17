<script setup>
// A Sleep block on an automation's board: what fires into it fires on after
// so many seconds, minutes or hours. Fired again while it waits, it starts
// over, so "switch the light off 5 minutes after the last motion".
import { inject } from 'vue';
import { Handle, Position, useVueFlow } from '@vue-flow/core';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import DurationInput from '@/Components/Automations/DurationInput.vue';
import { duration_text } from '@/composables/use_automations';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { amount: 30, unit: 'seconds' }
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
</script>

<template>
    <BlockCard :id="id" title="Sleep" :subtitle="`Waits ${duration_text(data)}`" icon="sym_r_hourglass_top" tone="orange" :selected="selected">
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="sleep">
            <DurationInput
                :amount="data.amount"
                :unit="data.unit"
                label="Wait"
                :disabled="!editable"
                @update="updateNodeData(props.id, $event)"
            />
            <div class="sleep__note">Fired again while it waits, it starts over.</div>
        </div>

        <BlockOutput handle="out" name="Then" when="after the wait" />
    </BlockCard>
</template>

<style scoped>
.sleep {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 4px 16px 8px;
}

.sleep__note {
    font-size: 12px;
    color: var(--md-on-surface-variant);
}
</style>
