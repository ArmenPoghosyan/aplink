<script setup>
// A time of day for an At or a Between block: on the clock, or the sunrise or
// sunset where the home is, give or take some minutes
import SegmentedButtons from '@/Components/Automations/SegmentedButtons.vue';
import { TIME_KINDS } from '@/composables/use_automations';

const props = defineProps({
    // { when: 'time', time: '07:30', offset: 0 }
    modelValue: {
        type: Object,
        required: true,
    },
    // What the time is, e.g. "From"
    label: {
        type: String,
        required: true,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue']);

const change = (changes) => emit('update:modelValue', { ...props.modelValue, ...changes });

// A time typed in full, e.g. "07:30"
const set_time = (time) => {
    if (/^\d{2}:\d{2}$/.test(time ?? '')) {
        change({ time });
    }
};

// Minutes before (less than 0) or after the sun, up to 12 hours either way
const set_offset = (text) => {
    const offset = Math.round(Number(text));

    if (text !== '' && text !== null && Math.abs(offset) <= 720) {
        change({ offset });
    }
};
</script>

<template>
    <div class="time-of-day">
        <SegmentedButtons
            :options="TIME_KINDS"
            :model-value="modelValue.when ?? 'time'"
            :label="`${label}: by`"
            :disabled="disabled"
            @update:model-value="(when) => change({ when, time: modelValue.time ?? '07:00', offset: modelValue.offset ?? 0 })"
        />

        <q-input
            v-if="(modelValue.when ?? 'time') === 'time'"
            class="nodrag"
            type="time"
            :model-value="modelValue.time"
            :label="label"
            :disable="disabled"
            outlined
            dense
            rounded
            @update:model-value="set_time"
        />

        <q-input
            v-else
            class="nodrag"
            type="number"
            :model-value="modelValue.offset ?? 0"
            min="-720"
            max="720"
            :label="`${label}: minutes after`"
            hint="Less than 0 is before, e.g. −15"
            suffix="min"
            :disable="disabled"
            outlined
            dense
            rounded
            @update:model-value="set_offset"
        />
    </div>
</template>

<style scoped>
.time-of-day {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
</style>
