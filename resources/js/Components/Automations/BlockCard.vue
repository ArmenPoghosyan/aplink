<script setup>
// The frame of a block on an automation's board: an icon in the block's colour
// family, its title, and a button that removes it with its wires
import { inject } from 'vue';
import { useVueFlow } from '@vue-flow/core';

const props = defineProps({
    // The block's id on the board
    id: {
        type: String,
        required: true,
    },
    title: {
        type: String,
        required: true,
    },
    subtitle: {
        type: String,
        default: '',
    },
    icon: {
        type: String,
        required: true,
    },
    // Colour family, e.g. "violet"
    tone: {
        type: String,
        default: 'cyan',
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const editable = inject('editable');

const { removeNodes } = useVueFlow();
</script>

<template>
    <div class="block-card" :class="[`tone-${tone}`, { 'block-card--selected': selected }]">
        <div class="block-card__header">
            <div class="block-card__icon">
                <q-icon :name="icon" size="20px" />
            </div>
            <div class="col" style="min-width: 0">
                <div class="block-card__title ellipsis">{{ title }}</div>
                <div v-if="subtitle" class="block-card__subtitle ellipsis">{{ subtitle }}</div>
            </div>
            <q-btn
                v-if="editable"
                flat
                round
                dense
                size="sm"
                icon="sym_r_close"
                class="nodrag"
                :aria-label="`Remove ${title}`"
                @click="removeNodes(props.id)"
            />
        </div>

        <slot />
    </div>
</template>

<style scoped>
.block-card {
    width: 280px;
    padding-bottom: 8px;
    border: 1px solid var(--md-outline-variant);
    border-radius: 24px;
    background: var(--md-surface);
    color: var(--md-on-surface);
    box-shadow: 0 1px 3px rgb(0 0 0 / 0.08);
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease;
}

.block-card--selected {
    border-color: var(--tone-solid);
    box-shadow: 0 0 0 1px var(--tone-solid), 0 4px 16px rgb(0 0 0 / 0.12);
}

.block-card__header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 8px 8px 12px;
}

.block-card__icon {
    flex: none;
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 12px;
    background: var(--tone-container);
    color: var(--tone-on-container);
}

.block-card__title {
    font-size: 15px;
    font-weight: 500;
    line-height: 1.3;
}

.block-card__subtitle {
    font-size: 12px;
    line-height: 1.3;
    color: var(--md-on-surface-variant);
}
</style>
