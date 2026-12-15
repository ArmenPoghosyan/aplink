<script setup>
// The home on show, by name in the header. It opens the list of homes: a
// bottom sheet on phones, a dropdown on larger screens.
import { ref } from 'vue';
import { useQuasar } from 'quasar';
import HomeList from '@/Components/Homes/HomeList.vue';

defineProps({
    home: {
        type: Object,
        required: true,
    },
    // Each with its rooms_count, devices_count and offline_devices_count
    homes: {
        type: Array,
        default: () => [],
    },
});

const $q = useQuasar();

const sheet_open = ref(false);

const open_sheet = () => {
    if ($q.screen.lt.sm) {
        sheet_open.value = true;
    }
};
</script>

<template>
    <button type="button" class="home-switcher" :aria-label="`Switch home, now ${home.name}`" @click="open_sheet">
        <span class="ellipsis">{{ home.name }}</span>
        <q-icon name="sym_r_expand_more" size="24px" />

        <q-menu v-if="!$q.screen.lt.sm" anchor="bottom left" self="top left" :offset="[0, 6]" style="min-width: 300px">
            <HomeList :home="home" :homes="homes" />
        </q-menu>

        <q-dialog v-model="sheet_open" position="bottom">
            <q-card class="home-sheet">
                <div class="home-sheet__handle" />
                <HomeList :home="home" :homes="homes" />
            </q-card>
        </q-dialog>
    </button>
</template>

<style scoped>
.home-switcher {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    min-width: 0;
    height: 44px;
    padding: 0 8px 0 12px;
    border: 0;
    border-radius: 22px;
    background: transparent;
    color: var(--md-on-surface);
    font: inherit;
    font-size: 22px;
    font-weight: 400;
    cursor: pointer;
    transition: background-color 0.2s ease;
}

.home-switcher:hover {
    background: color-mix(in srgb, var(--md-on-surface) 8%, transparent);
}

.home-switcher:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.home-sheet {
    width: 100%;
    padding-bottom: env(safe-area-inset-bottom);
    border-radius: 28px 28px 0 0 !important;
}

.home-sheet__handle {
    width: 32px;
    height: 4px;
    margin: 12px auto 4px;
    border-radius: 2px;
    background: var(--md-outline-variant);
}
</style>
