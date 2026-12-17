<script setup>
// A value of one of a device's states, picked the way the state is set: a
// switch for on or off, a number, a colour, or one of a mode's settings.
// Compact, it fits on a row after the state's name: no label, a narrow field.
import { computed, ref } from 'vue';
import MdSwitch from '@/Components/MdSwitch.vue';
import { hex_to_int, int_to_hex, mode_options } from '@/composables/use_devices';

const props = defineProps({
    device: {
        type: Object,
        required: true,
    },
    // { field, type, min, max, control, options }
    ability: {
        type: Object,
        required: true,
    },
    modelValue: {
        type: [Boolean, Number],
        default: null,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue']);

const type = computed(() => props.ability.control.type);
const label = computed(() => props.ability.control.label);

const set_number = (text) => emit('update:modelValue', text === '' || text === null ? null : Number(text));

// A mode's settings, narrowed down by what's typed, e.g. among 300 effects
const search = ref('');
const options = computed(() => {
    const needle = search.value.trim().toLowerCase();
    const all = mode_options(props.device, props.ability);

    return needle ? all.filter((option) => option.label.toLowerCase().includes(needle)) : all;
});

const filter = (text, update) => update(() => (search.value = text));
</script>

<template>
    <div v-if="type === 'toggle'" class="value-switch">
        <MdSwitch
            class="nodrag"
            :model-value="Boolean(modelValue)"
            :disabled="disabled"
            :label="label"
            @update:model-value="emit('update:modelValue', $event)"
        />
        <span v-if="!compact">{{ modelValue ? 'On' : 'Off' }}</span>
    </div>

    <label v-else-if="type === 'color'" class="value-color nodrag">
        <input
            type="color"
            :value="int_to_hex(modelValue ?? 0xffffff)"
            :disabled="disabled"
            :aria-label="label"
            @input="emit('update:modelValue', hex_to_int($event.target.value))"
        />
        <span v-if="!compact">{{ modelValue === null ? 'Pick a colour' : int_to_hex(modelValue).toUpperCase() }}</span>
    </label>

    <q-select
        v-else-if="type === 'mode'"
        class="nodrag"
        :class="{ 'value-compact value-compact--wide': compact }"
        :model-value="modelValue"
        :options="options"
        :disable="disabled"
        :label="compact ? undefined : label"
        :aria-label="label"
        outlined
        dense
        rounded
        emit-value
        map-options
        use-input
        input-debounce="0"
        options-dense
        @filter="filter"
        @update:model-value="emit('update:modelValue', $event)"
    />

    <q-input
        v-else
        class="nodrag"
        :class="{ 'value-compact': compact }"
        type="number"
        :model-value="modelValue"
        :min="ability.min"
        :max="ability.max"
        :suffix="ability.control.unit"
        :disable="disabled"
        :label="compact ? undefined : label"
        :aria-label="label"
        outlined
        dense
        rounded
        @update:model-value="set_number"
    />
</template>

<style scoped>
/* On a row after the state's name */
.value-compact {
    width: 96px;
}

.value-compact--wide {
    width: 136px;
}

.value-switch,
.value-color {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 40px;
    font-size: 14px;
    font-weight: 500;
}

.value-color input {
    width: 40px;
    height: 32px;
    padding: 0;
    border: 1px solid var(--md-outline-variant);
    border-radius: 10px;
    background: none;
    cursor: pointer;
}

.value-color input::-webkit-color-swatch-wrapper {
    padding: 3px;
}

.value-color input::-webkit-color-swatch {
    border: 0;
    border-radius: 7px;
}
</style>
