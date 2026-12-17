<script setup>
// The app's frame. A header with the home switcher, theme and account; the
// main sections in a navigation rail (a bottom bar on phones); and the page
// itself in one large rounded card beside them. Until the stores are loaded,
// only the logo shows.
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import AppLogo from '@/Components/AppLogo.vue';
import HomeSwitcher from '@/Components/Homes/HomeSwitcher.vue';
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
    // The page fills the card to its bottom, with only a thin margin, e.g. a board
    fill: {
        type: Boolean,
        default: false,
    },
});

const $q = useQuasar();
const store = useStore();

store.dispatch('app/load', usePage().props.auth.user.uuid);

const loaded = computed(() => store.state.app.loaded);
const current_home = computed(() => store.getters['homes/current']);
const is_compact = computed(() => $q.screen.lt.sm);

// Each item is active on any of its routes. The home's sections need a home.
// Devices goes straight to the home, without the dashboard's redirect.
const nav_items = computed(() =>
    [
        {
            label: 'Devices',
            icon: 'sym_r_devices',
            url: current_home.value ? route('homes.show', current_home.value.uuid) : route('dashboard'),
            routes: ['dashboard', 'homes.show'],
        },
        current_home.value && {
            label: 'Automations',
            icon: 'sym_r_account_tree',
            url: route('automations.index'),
            routes: ['automations.index', 'automations.edit'],
        },
        current_home.value && {
            label: 'Activity',
            icon: 'sym_r_history',
            url: route('activity.index'),
            routes: ['activity.index'],
        },
        current_home.value && {
            label: 'Boards',
            icon: 'sym_r_developer_board',
            url: route('boards.index'),
            routes: ['boards.index'],
        },
        current_home.value && {
            label: 'Settings',
            icon: 'sym_r_tune',
            url: route('homes.edit', current_home.value.uuid),
            routes: ['homes.edit'],
        },
        // Phones reach it through the menu in the header, to keep their bar to five
        { label: 'Profile', icon: 'sym_r_person', url: route('profile.edit'), routes: ['profile.edit'], in_bar: false },
    ].filter(Boolean),
);

// The phones' bar: up to five
const bar_items = computed(() => nav_items.value.filter((item) => item.in_bar !== false));

const is_active = (item) => item.routes.some((name) => route().current(name));

// A section's page is fetched once the pointer is on its item (a mouse over
// it, or a finger down), so it's often there by the time the click lands
const prefetch = (item) => {
    if (!is_active(item)) {
        router.prefetch(item.url, { method: 'get' }, { cacheFor: '10s' });
    }
};
</script>

<template>
    <div v-if="!loaded" class="app-splash">
        <AppLogo height="40px" />
        <q-spinner size="28px" class="app-splash__spinner" />
    </div>

    <q-layout v-else view="hHh LpR lFf">
        <q-header class="app-header">
            <q-toolbar class="app-header__bar">
                <a v-bind="link_to(route('dashboard'))" class="app-header__logo" aria-label="APLink home">
                    <AppLogo mark_only height="30px" />
                </a>

                <HomeSwitcher v-if="current_home" />
                <AppLogo v-else height="26px" class="q-ml-sm" />

                <q-space />

                <ThemeToggle />
                <UserMenu class="q-ml-xs" />
            </q-toolbar>
        </q-header>

        <!-- Tablets and desktops: navigation rail -->
        <q-drawer v-if="!is_compact" :model-value="true" side="left" :width="88" behavior="desktop">
            <nav class="app-rail" aria-label="Main">
                <a
                    v-for="item in nav_items"
                    :key="item.label"
                    class="nav-item"
                    :class="{ 'nav-item--active': is_active(item) }"
                    :aria-current="is_active(item) ? 'page' : undefined"
                    v-bind="link_to(item.url)"
                    @pointerenter="prefetch(item)"
                >
                    <span class="nav-item__indicator">
                        <q-icon :name="item.icon" size="24px" />
                    </span>
                    <span class="nav-item__label">{{ item.label }}</span>
                </a>
            </nav>
        </q-drawer>

        <!-- Phones: navigation bar -->
        <q-footer v-if="is_compact" class="app-nav-bar">
            <nav class="row no-wrap" aria-label="Main">
                <a
                    v-for="item in bar_items"
                    :key="item.label"
                    class="nav-item col"
                    :class="{ 'nav-item--active': is_active(item) }"
                    :aria-current="is_active(item) ? 'page' : undefined"
                    v-bind="link_to(item.url)"
                    @pointerenter="prefetch(item)"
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
                <div class="app-content" :class="{ 'app-content--fill': fill }">
                    <header v-if="title" class="app-content__header">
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
.app-splash {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 24px;
    min-height: 100vh;
    background: var(--app-frame);
}

.app-splash__spinner {
    color: var(--md-primary);
}

.app-header__bar {
    min-height: 64px;
    padding: 0 12px 0 16px;
}

.app-header__logo {
    display: grid;
    place-items: center;
    flex: none;
    height: 44px;
    margin-right: 8px;
    color: inherit;
    text-decoration: none;
}

/* The logo over the rail, so the home's name starts where the page's card does */
@media (min-width: 600px) {
    .app-header__bar {
        padding: 0 16px 0 0;
    }

    .app-header__logo {
        width: 88px;
        margin-right: 0;
    }
}

/* Quasar gives the drawer its own background; the rail belongs to the frame */
:deep(.q-drawer) {
    background: var(--app-frame);
}

.app-rail {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 12px;
    padding-top: 8px;
}

/* The page in one large card, set apart from the frame */
.app-page {
    display: flex;
    flex-direction: column;
}

.app-content {
    flex: 1;
    min-width: 0;
    padding: 24px 16px 32px;
    border-radius: 28px 28px 0 0;
    background: var(--md-surface);
}

.app-content__header {
    margin-bottom: 24px;
}

@media (min-width: 600px) {
    .app-page {
        padding: 0 16px 16px 0;
    }

    .app-content {
        padding: 32px 40px 48px;
        border-radius: 28px;
    }
}

.app-content--fill {
    display: flex;
    flex-direction: column;
    padding: 8px;
}

@media (min-width: 600px) {
    .app-content--fill {
        padding: 12px;
    }
}

.app-nav-bar {
    background: var(--app-frame);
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
    font-weight: 500;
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
