<script setup>
// A Between block on an automation's board: Then is on within a window of the
// day, like 22:00 to 06:00, and Else outside it. The window opens on the days
// picked, and closes the next day when it closes earlier than it opens. The
// moment it opens or closes, the blocks after it run.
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
    // { from: { when, time, offset }, to: { when, time, offset }, days: [1, ..., 7] }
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

const subtitle = computed(() => `${time_text(props.data.from)} – ${time_text(props.data.to)} · ${days_text(props.data.days)}`);

// Two clock times, the second earlier: the window goes past midnight
const overnight = computed(
    () => props.data.from.when === 'time' && props.data.to.when === 'time' && props.data.to.time <= props.data.from.time,
);
</script>

<template>
    <BlockCard :id="id" title="Between" :subtitle="subtitle" icon="sym_r_schedule" tone="orange" :selected="selected">
        <div class="between">
            <TimeOfDayInput
                :model-value="data.from"
                label="From"
                :disabled="!editable"
                @update:model-value="(from) => updateNodeData(props.id, { from })"
            />
            <TimeOfDayInput
                :model-value="data.to"
                label="To"
                :disabled="!editable"
                @update:model-value="(to) => updateNodeData(props.id, { to })"
            />
            <div v-if="overnight" class="between__note">Till the next morning, past midnight.</div>

            <div class="between__label">Opens on</div>
            <DaysPicker :model-value="data.days" :disabled="!editable" @update:model-value="(days) => updateNodeData(props.id, { days })" />
            <HomeTimeNote :sun="uses_sun(data.from) || uses_sun(data.to)" />
        </div>

        <BlockOutput handle="out" name="Then" when="opens" />
        <BlockOutput handle="else" name="Else" when="closes" />
    </BlockCard>
</template>

<style scoped>
.between {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 4px 16px 8px;
}

.between__note,
.between__label {
    font-size: 12px;
    color: var(--md-on-surface-variant);
}

.between__label {
    margin-bottom: -4px;
}
</style>
