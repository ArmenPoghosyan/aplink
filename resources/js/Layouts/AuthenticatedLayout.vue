<script setup>
// Material 3 app shell: a navigation rail beside the content on tablets and
// desktops, a top app bar plus a bottom navigation bar on phones.
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useQuasar } from 'quasar';
import AppLogo from '@/Components/AppLogo.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import UserMenu from '@/Components/UserMenu.vue';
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

const page = usePage();
const $q = useQuasar();
const current_home = computed(() => page.props.current_home);
const is_compact = computed(() => $q.screen.lt.sm);

// Each item is active on any of its routes
const nav_items = computed(() =>
    [
        { label: 'Home', icon: 'sym_r_home', url: route('dashboard'), routes: ['dashboard', 'homes.show'] },
        current_home.value && {
            label: 'Settings',
            icon: 'sym_r_tune',
            url: route('homes.edit', current_home.value.id),
            routes: ['homes.edit'],
        },
        { label: 'Profile', icon: 'sym_r_person', url: route('profile.edit'), routes: ['profile.edit'] },
    ].filter(Boolean),
);

const is_active = (item) => item.routes.some((name) => route().current(name));
</script>

<template>
    <q-layout view="lHh lpR lFf">
        <!-- Phones: top app bar -->
        <q-header v-if="is_compact" class="app-header">
            <q-toolbar class="q-px-md" style="min-height: 64px">
                <a v-bind="link_to(route('dashboard'))" class="app-shell__logo">
                    <AppLogo height="30px" />
                </a>
                <q-space />
                <ThemeToggle />
                <UserMenu class="q-ml-xs" />
            </q-toolbar>
        </q-header>

        <!-- Tablets and desktops: navigation rail -->
        <q-drawer v-else :model-value="true" side="left" :width="96" behavior="desktop" class="app-rail">
            <div class="app-rail__inner column items-center no-wrap full-height q-py-lg">
                <a v-bind="link_to(route('dashboard'))" class="app-shell__logo" aria-label="APLink home">
                    <AppLogo mark_only height="36px" />
                </a>

                <nav class="column items-center q-mt-xl" style="gap: 12px" aria-label="Main">
                    <a
                        v-for="item in nav_items"
                        :key="item.label"
                        class="nav-item"
                        :class="{ 'nav-item--active': is_active(item) }"
                        :aria-current="is_active(item) ? 'page' : undefined"
                        v-bind="link_to(item.url)"
                    >
                        <span class="nav-item__indicator">
                            <q-icon :name="item.icon" size="24px" />
                        </span>
                        <span class="nav-item__label">{{ item.label }}</span>
                    </a>
                </nav>

                <q-space />

                <ThemeToggle />
                <UserMenu anchor="top right" self="bottom left" class="q-mt-sm" />
            </div>
        </q-drawer>

        <!-- Phones: navigation bar -->
        <q-footer v-if="is_compact" class="app-nav-bar">
            <nav class="row no-wrap" aria-label="Main">
                <a
                    v-for="item in nav_items"
                    :key="item.label"
                    class="nav-item col"
                    :class="{ 'nav-item--active': is_active(item) }"
                    :aria-current="is_active(item) ? 'page' : undefined"
                    v-bind="link_to(item.url)"
                >
                    <span class="nav-item__indicator">
                        <q-icon :name="item.icon" size="24px" />
                    </span>
                    <span class="nav-item__label">{{ item.label }}</span>
                </a>
            </nav>
        </q-footer>

        <q-page-container>
            <q-page class="app-page">
                <div class="max-width-xl q-mx-auto">
                    <header v-if="title" class="q-mb-lg">
                        <h1 class="md-headline">{{ title }}</h1>
                        <div v-if="subtitle" class="text-body1 text-muted q-mt-xs">{{ subtitle }}</div>
                    </header>

                    <slot />
                </div>
            </q-page>
        </q-page-container>
    </q-layout>
</template>

<style scoped>
.app-shell__logo {
    display: block;
    color: inherit;
    text-decoration: none;
}

/* Covers Quasar's default drawer background */
.app-rail__inner {
    background: var(--md-surface);
}

.app-page {
    padding: 24px 16px 32px;
}

@media (min-width: 600px) {
    .app-page {
        padding: 32px 32px 48px;
    }
}

.app-nav-bar {
    background: var(--md-surface-container);
    color: var(--md-on-surface);
    padding-bottom: env(safe-area-inset-bottom);
}

/* Material 3 navigation item: icon inside a pill indicator, label below */
.nav-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    padding: 12px 0 16px;
    color: var(--md-on-surface-variant);
    text-decoration: none;
    -webkit-tap-highlight-color: transparent;
}

.app-rail .nav-item {
    padding: 0;
}

.nav-item__indicator {
    display: grid;
    place-items: center;
    width: 64px;
    height: 32px;
    border-radius: 16px;
    transition: background-color 0.2s ease;
}

.app-rail .nav-item__indicator {
    width: 56px;
}

.nav-item:hover .nav-item__indicator {
    background: color-mix(in srgb, var(--md-on-surface) 8%, transparent);
}

.nav-item:focus-visible {
    outline: none;
}

.nav-item:focus-visible .nav-item__indicator {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.nav-item__label {
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 0.02em;
}

.nav-item--active {
    color: var(--md-on-surface);
}

.nav-item--active .nav-item__indicator,
.nav-item--active:hover .nav-item__indicator {
    background: var(--md-secondary-container);
    color: var(--md-on-secondary-container);
}

.nav-item--active .nav-item__label {
    font-weight: 700;
}
</style>
