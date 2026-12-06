<script setup>
// Card with a title + description header, used for settings sections.
defineProps({
    title: {
        type: String,
        required: true,
    },
    description: {
        type: String,
        default: '',
    },
    icon: {
        type: String,
        default: '',
    },
    // Colour family of the icon, e.g. "violet"
    tone: {
        type: String,
        default: 'cyan',
    },
});
</script>

<template>
    <q-card flat class="app-card">
        <q-card-section class="row items-start no-wrap q-pa-lg" style="gap: 16px">
            <div v-if="icon" class="section-card__icon" :class="`tone-${tone}`">
                <q-icon :name="icon" size="24px" />
            </div>
            <div class="col" style="min-width: 0">
                <div class="md-title">{{ title }}</div>
                <div v-if="description" class="text-body2 text-muted q-mt-xs">{{ description }}</div>
            </div>
            <slot name="action" />
        </q-card-section>

        <q-card-section class="q-pt-none q-px-lg q-pb-lg">
            <slot />
        </q-card-section>
    </q-card>
</template>

<style scoped>
.section-card__icon {
    flex: none;
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    border-radius: 16px;
    background: var(--tone-container);
    color: var(--tone-on-container);
}
</style>
