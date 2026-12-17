<script setup>
// The frame of a block on an automation's board: an icon in the block's colour
// family, its title, the block's own small buttons (the actions slot), and a
// button that removes it with its wires. It lights up
// the moment the block acts, and while the block waits it counts down to when
// it fires next.
import { computed, inject } from 'vue';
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
const activity = inject('activity');

const { removeNodes } = useVueFlow();

const lit = computed(() => activity.is_lit(props.id));

const two_digits = (number) => String(number).padStart(2, '0');

// How long till it fires next, e.g. "12s", "4:05", "1:02:03"; empty while it doesn't wait
const countdown = computed(() => {
    const due = activity.due(props.id);

    if (due === null) {
        return '';
    }

    const left = Math.max(0, Math.ceil((due - activity.now.value) / 1000));
    const hours = Math.floor(left / 3600);
    const minutes = Math.floor((left % 3600) / 60);
    const seconds = left % 60;

    if (hours) {
        return `${hours}:${two_digits(minutes)}:${two_digits(seconds)}`;
    }

    return minutes ? `${minutes}:${two_digits(seconds)}` : `${seconds}s`;
});
</script>

<template>
    <div class="block-card" :class="[`tone-${tone}`, { 'block-card--selected': selected, 'block-card--lit': lit }]">
        <div class="block-card__header">
            <div class="block-card__icon">
                <q-icon :name="icon" size="20px" />
            </div>
            <div class="col" style="min-width: 0">
                <div class="block-card__title ellipsis">{{ title }}</div>
                <div v-if="subtitle" class="block-card__subtitle ellipsis">{{ subtitle }}</div>
            </div>
            <span v-if="countdown" class="block-card__countdown" :title="`Fires next in ${countdown}`">
                <q-icon name="sym_r_timer" size="16px" />
                {{ countdown }}
            </span>
            <slot name="actions" />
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
    /* Fades out slowly once it has acted */
    transition:
        border-color 0.6s ease,
        box-shadow 0.6s ease;
}

.block-card--selected {
    border-color: var(--tone-solid);
    box-shadow: 0 0 0 1px var(--tone-solid), 0 4px 16px rgb(0 0 0 / 0.12);
    transition-duration: 0.15s;
}

/* It has just acted: a glow in its colour family */
.block-card--lit {
    border-color: var(--tone-solid);
    box-shadow:
        0 0 0 3px color-mix(in srgb, var(--tone-solid) 45%, transparent),
        0 0 28px color-mix(in srgb, var(--tone-solid) 50%, transparent);
    transition-duration: 0.15s;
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

.block-card__countdown {
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border-radius: 10px;
    background: var(--tone-container);
    color: var(--tone-on-container);
    font-size: 12px;
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}

.block-card__subtitle {
    font-size: 12px;
    line-height: 1.3;
    color: var(--md-on-surface-variant);
}
</style>
