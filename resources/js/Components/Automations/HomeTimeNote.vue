<script setup>
// Under an At or a Between block: whose time of day it goes by, and what the
// home still needs for it, with a link to the home's settings
import { computed, inject } from 'vue';
import { useStore } from 'vuex';
import { link_to } from '@/composables/use_link';

const props = defineProps({
    // Whether the block goes by sunrise or sunset
    sun: {
        type: Boolean,
        default: false,
    },
});

const store = useStore();
const home_uuid = inject('home_uuid');
const home = computed(() => store.getters['homes/find'](home_uuid.value));

const has_place = computed(() => home.value?.latitude !== null && home.value?.latitude !== undefined);
</script>

<template>
    <div v-if="home" class="home-time" :class="{ 'home-time--missing': sun && !has_place }">
        <template v-if="sun && !has_place">
            The home has no location to go by the sun yet.
            <a v-bind="link_to(route('homes.edit', home.uuid))" class="nodrag">Set it</a>
        </template>
        <template v-else-if="home.timezone === 'UTC'">
            In UTC time.
            <a v-bind="link_to(route('homes.edit', home.uuid))" class="nodrag">Set the home's time zone</a>
        </template>
        <template v-else>In {{ home.timezone.replaceAll('_', ' ') }} time</template>
    </div>
</template>

<style scoped>
.home-time {
    font-size: 12px;
    color: var(--md-on-surface-variant);
}

.home-time--missing {
    color: var(--q-negative);
}

.home-time a {
    color: var(--md-primary);
    font-weight: 500;
}
</style>
