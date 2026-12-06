<script setup>
// Picks one setting of a mode, e.g. a light's speed or effect. A few settings
// show as a row of buttons; a long list, like the effects, as a searchable list.
import { computed, ref } from 'vue';

const props = defineProps({
    // [{ value, label }], in order
    options: {
        type: Array,
        required: true,
    },
    value: {
        type: Number,
        default: null,
    },
    label: {
        type: String,
        default: '',
    },
    icon: {
        type: String,
        default: '',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['change']);

const as_buttons = computed(() => props.options.length <= 5);

// The list narrowed down by what is typed into it
const search = ref('');
const shown = computed(() => {
    const needle = search.value.trim().toLowerCase();

    return needle ? props.options.filter((option) => option.label.toLowerCase().includes(needle)) : props.options;
});

const filter = (text, update) => update(() => (search.value = text));

const pick = (value) => {
    if (value !== null && value !== props.value) {
        emit('change', value);
    }
};
</script>

<template>
    <div class="mode-picker full-width">
        <q-btn-toggle
            v-if="as_buttons"
            :model-value="value"
            :options="options"
            :disable="disabled"
            spread
            unelevated
            rounded
            no-caps
            toggle-color="primary"
            class="mode-picker__buttons"
            :aria-label="label"
            @update:model-value="pick"
        />

        <q-select
            v-else
            :model-value="value"
            :options="shown"
            :disable="disabled"
            outlined
            emit-value
            map-options
            use-input
            fill-input
            hide-selected
            input-debounce="0"
            options-dense
            :behavior="$q.screen.lt.sm ? 'dialog' : 'menu'"
            @filter="filter"
            @popup-hide="search = ''"
            @update:model-value="pick"
        >
            <template v-if="icon" #prepend><q-icon :name="icon" /></template>
            <template #no-option>
                <q-item>
                    <q-item-section class="text-muted">Nothing matches</q-item-section>
                </q-item>
            </template>
        </q-select>
    </div>
</template>

<style scoped>
.mode-picker__buttons {
    border-radius: 20px;
    background: var(--md-surface-container);
}
</style>
