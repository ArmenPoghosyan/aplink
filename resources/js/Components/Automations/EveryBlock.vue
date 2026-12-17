<script setup>
// An Every block on an automation's board: it fires every so many seconds,
// minutes or hours, on the clock, so every 5 minutes is at :00, :05, :10...
import { inject } from 'vue';
import { useVueFlow } from '@vue-flow/core';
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
    // { amount: 5, unit: 'minutes' }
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
    <BlockCard :id="id" title="Every" :subtitle="duration_text(data)" icon="sym_r_update" tone="orange" :selected="selected">
        <div class="every">
            <DurationInput
                :amount="data.amount"
                :unit="data.unit"
                label="Every"
                :disabled="!editable"
                @update="updateNodeData(props.id, $event)"
            />
            <div class="every__note">On the clock, e.g. every 5 minutes is at :00, :05, :10…</div>
        </div>

        <BlockOutput handle="out" name="Then" when="each time" />
    </BlockCard>
</template>

<style scoped>
.every {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 4px 16px 8px;
}

.every__note {
    font-size: 12px;
    color: var(--md-on-surface-variant);
}
</style>
