<script setup>
// The user's boards: which are online, their details and commands, and the
// devices each one drives
import { computed, ref } from 'vue';
import { Head, usePoll } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import BoardCard from '@/Components/Boards/BoardCard.vue';

const props = defineProps({
    boards: {
        type: Array,
        default: () => [],
    },
    device_types: {
        type: Object,
        default: () => ({}),
    },
    abilities: {
        type: Object,
        default: () => ({}),
    },
});

// Boards come online and go offline
usePoll(15000, { only: ['boards'] });

const pluralize = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

const offline_count = computed(() => props.boards.filter((board) => !board.is_online).length);

const summary = computed(() =>
    [pluralize(props.boards.length, 'board'), offline_count.value ? `${offline_count.value} offline` : null]
        .filter(Boolean)
        .join(' · '),
);

const filters = [
    { value: 'all', label: 'All' },
    { value: 'online', label: 'Online' },
    { value: 'offline', label: 'Offline' },
];

const filter = ref('all');

const shown_boards = computed(() => {
    if (filter.value === 'all') {
        return props.boards;
    }

    return props.boards.filter((board) => board.is_online === (filter.value === 'online'));
});
</script>

<template>
    <AuthenticatedLayout title="Boards" :subtitle="summary">
        <Head title="Boards" />

        <div v-if="!boards.length" class="boards-empty">
            <q-icon name="sym_r_developer_board" size="40px" />
            <div class="md-title q-mt-md">No boards yet</div>
            <div class="text-body1 text-muted q-mt-sm">A board appears here once it's linked to your account.</div>
        </div>

        <div v-else class="boards-page">
            <div class="boards-page__filters" role="radiogroup" aria-label="Show boards">
                <button
                    v-for="option in filters"
                    :key="option.value"
                    type="button"
                    role="radio"
                    class="filter-chip"
                    :class="{ 'filter-chip--selected': filter === option.value }"
                    :aria-checked="filter === option.value"
                    @click="filter = option.value"
                >
                    <q-icon v-if="filter === option.value" name="sym_r_check" size="18px" />
                    {{ option.label }}
                </button>
            </div>

            <BoardCard
                v-for="(board, index) in shown_boards"
                :key="board.uuid"
                :board="board"
                :device_types="device_types"
                :abilities="abilities"
                :start_open="index === 0 && boards.length === 1"
            />

            <div v-if="!shown_boards.length" class="text-body1 text-muted q-pa-md">
                No {{ filter }} boards right now.
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.boards-page {
    display: flex;
    flex-direction: column;
    gap: 12px;
    max-width: 960px;
}

.boards-page__filters {
    display: flex;
    gap: 8px;
    margin-bottom: 8px;
}

/* Material 3 filter chip */
.filter-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 36px;
    padding: 0 16px;
    border: 1px solid var(--md-outline-variant);
    border-radius: 10px;
    background: transparent;
    color: var(--md-on-surface-variant);
    font: inherit;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.filter-chip:hover {
    background: color-mix(in srgb, var(--md-on-surface) 6%, transparent);
}

.filter-chip:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.filter-chip--selected,
.filter-chip--selected:hover {
    border-color: transparent;
    background: var(--md-secondary-container);
    color: var(--md-on-secondary-container);
}

.boards-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 56px 24px;
    border-radius: 28px;
    background: var(--md-surface-container-low);
    color: var(--md-on-surface);
    text-align: center;
}
</style>
