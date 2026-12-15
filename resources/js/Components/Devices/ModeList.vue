<script setup>
// Every setting of a mode, e.g. all the effects of a light, as a list to search.
// The chosen one is ticked, and picking another applies it straight away.
import { computed, nextTick, onMounted, ref } from 'vue';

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
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['change']);

const search = ref('');

const shown = computed(() => {
    const needle = (search.value ?? '').trim().toLowerCase();

    return needle ? props.options.filter((option) => option.label.toLowerCase().includes(needle)) : props.options;
});

const pick = (value) => {
    if (value !== props.value) {
        emit('change', value);
    }
};

// Opens on the chosen one
const list = ref(null);

onMounted(() =>
    nextTick(() => list.value?.querySelector('[aria-checked="true"]')?.scrollIntoView({ block: 'center' })),
);
</script>

<template>
    <div class="mode-list">
        <div class="mode-list__search">
            <q-input v-model="search" outlined rounded dense clearable placeholder="Search">
                <template #prepend><q-icon name="sym_r_search" /></template>
            </q-input>
        </div>

        <div ref="list" class="mode-list__items" role="radiogroup" :aria-label="label">
            <button
                v-for="option in shown"
                :key="option.value"
                type="button"
                role="radio"
                class="mode-list__item"
                :class="{ 'mode-list__item--selected': option.value === value }"
                :aria-checked="option.value === value"
                :disabled="disabled"
                @click="pick(option.value)"
            >
                <span class="col ellipsis">{{ option.label }}</span>
                <q-icon v-if="option.value === value" name="sym_r_check" size="22px" />
            </button>

            <div v-if="!shown.length" class="text-body2 text-muted q-pa-md">Nothing matches</div>
        </div>
    </div>
</template>

<style scoped>
/* The search stays in reach while the list scrolls under it */
.mode-list__search {
    position: sticky;
    top: -16px;
    z-index: 1;
    margin: -16px -24px 8px;
    padding: 16px 24px 8px;
    background: var(--md-surface);
}

:global(.body--dark) .mode-list__search {
    background: var(--md-surface-container);
}

.mode-list__items {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.mode-list__item {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 52px;
    padding: 0 16px 0 20px;
    border: 0;
    border-radius: 26px;
    background: transparent;
    color: var(--md-on-surface);
    font: inherit;
    font-size: 15px;
    text-align: left;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.mode-list__item:hover:not(:disabled) {
    background: color-mix(in srgb, var(--md-on-surface) 6%, transparent);
}

.mode-list__item:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.mode-list__item:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

/* In the device's colour */
.mode-list__item--selected,
.mode-list__item--selected:hover:not(:disabled) {
    background: var(--tone-container);
    color: var(--tone-on-container);
    font-weight: 500;
}

.mode-list__item--selected .q-icon {
    color: var(--tone-solid);
}
</style>
