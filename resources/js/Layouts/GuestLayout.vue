<script setup>
import AppLogo from '@/Components/AppLogo.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { link_to } from '@/composables/use_link';

defineProps({
    title: {
        type: String,
        default: '',
    },
    subtitle: {
        type: String,
        default: '',
    },
});
</script>

<template>
    <q-layout view="hHh lpR fFf">
        <q-page-container>
            <q-page class="app-glow column items-center justify-center q-pa-md">
                <div class="absolute-top-right q-pa-md">
                    <ThemeToggle />
                </div>

                <a v-bind="link_to('/')" class="q-mb-xl" style="text-decoration: none; color: inherit">
                    <AppLogo height="52px" />
                </a>

                <div class="guest-card max-width-sm">
                    <div v-if="title" class="q-mb-lg">
                        <h1 class="md-headline">{{ title }}</h1>
                        <div v-if="subtitle" class="text-body1 text-muted q-mt-sm">{{ subtitle }}</div>
                    </div>

                    <slot />
                </div>

                <div v-if="$slots.footer" class="q-mt-lg text-body2">
                    <slot name="footer" />
                </div>
            </q-page>
        </q-page-container>
    </q-layout>
</template>

<style scoped>
/* Frosted card over the colourful mesh */
.guest-card {
    padding: 32px 28px;
    border-radius: 32px;
    background: color-mix(in srgb, var(--md-surface-container-lowest) 82%, transparent);
    backdrop-filter: saturate(160%) blur(24px);
    box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.6) inset,
        0 24px 64px -24px rgba(20, 40, 90, 0.35);
}

:global(.body--dark) .guest-card {
    background: color-mix(in srgb, var(--md-surface-container) 78%, transparent);
    box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.06) inset,
        0 24px 64px -24px rgba(0, 0, 0, 0.6);
}

@media (min-width: 600px) {
    .guest-card {
        padding: 40px;
    }
}
</style>
