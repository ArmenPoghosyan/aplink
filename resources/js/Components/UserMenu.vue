<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { useStore } from 'vuex';
import { link_to } from '@/composables/use_link';

defineProps({
    // Where the menu opens from: below the avatar, or beside it in the rail
    anchor: {
        type: String,
        default: 'bottom right',
    },
    self: {
        type: String,
        default: 'top right',
    },
});

const store = useStore();
const user = computed(() => store.state.app.user);
const user_initial = computed(() => user.value.name.charAt(0).toUpperCase());

const log_out = () => router.post(route('logout'));
</script>

<template>
    <q-btn flat round :aria-label="`Account: ${user.name}`" class="user-menu">
        <q-avatar size="40px" class="user-menu__avatar">{{ user_initial }}</q-avatar>

        <q-menu :anchor="anchor" :self="self" :offset="[8, 8]">
            <q-list style="min-width: 240px" class="q-py-sm">
                <q-item>
                    <q-item-section avatar>
                        <q-avatar size="40px" class="user-menu__avatar">{{ user_initial }}</q-avatar>
                    </q-item-section>
                    <q-item-section>
                        <q-item-label class="text-weight-bold">{{ user.name }}</q-item-label>
                        <q-item-label caption>{{ user.email }}</q-item-label>
                    </q-item-section>
                </q-item>
                <q-separator spaced />
                <q-item v-close-popup clickable v-bind="link_to(route('profile.edit'))">
                    <q-item-section avatar><q-icon name="sym_r_person" /></q-item-section>
                    <q-item-section>Profile</q-item-section>
                </q-item>
                <q-item v-close-popup clickable @click="log_out">
                    <q-item-section avatar><q-icon name="sym_r_logout" /></q-item-section>
                    <q-item-section>Log out</q-item-section>
                </q-item>
            </q-list>
        </q-menu>
    </q-btn>
</template>

<style scoped>
.user-menu__avatar {
    background: var(--brand-gradient);
    color: #ffffff;
    font-weight: 700;
}
</style>
