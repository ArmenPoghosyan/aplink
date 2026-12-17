<script setup>
// An At block on an automation's board: it fires at a time of day, or at sunrise
// or sunset give or take some minutes, on the days of the week picked
import { computed, inject } from 'vue';
import { useVueFlow } from '@vue-flow/core';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import DaysPicker from '@/Components/Automations/DaysPicker.vue';
import HomeTimeNote from '@/Components/Automations/HomeTimeNote.vue';
import TimeOfDayInput from '@/Components/Automations/TimeOfDayInput.vue';
import { days_text, time_text, uses_sun } from '@/composables/use_automations';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { when: 'time', time: '07:30', offset: 0, days: [1, 2, 3, 4, 5] }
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

const subtitle = computed(() => `${time_text(props.data)} · ${days_text(props.data.days)}`);
</script>

<template>
    <BlockCard :id="id" title="At" :subtitle="subtitle" icon="sym_r_alarm" tone="orange" :selected="selected">
        <div class="at">
            <TimeOfDayInput
                :model-value="data"
                label="At"
                :disabled="!editable"
                @update:model-value="({ when, time, offset }) => updateNodeData(props.id, { when, time, offset })"
            />
            <DaysPicker :model-value="data.days" :disabled="!editable" @update:model-value="(days) => updateNodeData(props.id, { days })" />
            <HomeTimeNote :sun="uses_sun(data)" />
        </div>

        <BlockOutput handle="out" name="Then" when="at the time" />
    </BlockCard>
</template>

<style scoped>
.at {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 4px 16px 8px;
}
</style>
