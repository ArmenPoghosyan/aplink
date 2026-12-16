<script setup>
// The user's homes to switch between, then adding a home and the settings of
// the one on show
import { computed } from 'vue';
import { useStore } from 'vuex';
import { link_to } from '@/composables/use_link';
import { home_summary } from '@/composables/use_homes';

const store = useStore();

const home = computed(() => store.getters['homes/current']);
const homes = computed(() => store.state.homes.homes);

const summary = (other_home) => home_summary(store.getters['homes/counts'](other_home.uuid));
</script>

<template>
    <q-list class="q-py-sm">
        <q-item-label header class="md-label">YOUR HOMES</q-item-label>

        <q-item
            v-for="other_home in homes"
            :key="other_home.uuid"
            v-close-popup
            clickable
            :active="other_home.uuid === home.uuid"
            active-class="text-primary"
            v-bind="link_to(route('homes.show', other_home.uuid))"
        >
            <q-item-section avatar><q-icon name="sym_r_home" /></q-item-section>
            <q-item-section>
                <q-item-label class="text-weight-bold">{{ other_home.name }}</q-item-label>
                <q-item-label caption>{{ summary(other_home) }}</q-item-label>
            </q-item-section>
            <q-item-section v-if="other_home.uuid === home.uuid" side>
                <q-icon name="sym_r_check" color="primary" />
            </q-item-section>
        </q-item>

        <q-separator spaced />

        <q-item v-close-popup clickable v-bind="link_to(route('homes.create'))">
            <q-item-section avatar><q-icon name="sym_r_add_home" /></q-item-section>
            <q-item-section>Add a home</q-item-section>
        </q-item>
        <q-item v-close-popup clickable v-bind="link_to(route('homes.edit', home.uuid))">
            <q-item-section avatar><q-icon name="sym_r_tune" /></q-item-section>
            <q-item-section>Home settings</q-item-section>
        </q-item>
    </q-list>
</template>
