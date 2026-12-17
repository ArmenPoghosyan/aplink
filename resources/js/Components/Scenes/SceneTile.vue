<script setup>
// A scene as a small tile among the devices on the dashboard, half as wide as
// a device's: tapping it sets the scene, running its board as the devices are
// now. Holding it still is a `long-press`, which picks it up to move it, for
// those who arrange the home. Its menu is on the Automations page.
import { onBeforeUnmount, ref } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';

const props = defineProps({
    scene: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['long-press']);

const $q = useQuasar();
const store = useStore();

// While it's being set, for the spinner. The devices change on screen as the
// server tells every open page.
const setting = ref(false);

const set_scene = async () => {
    setting.value = true;

    try {
        await store.dispatch('automations/run', props.scene.uuid);
        $q.notify({ icon: 'sym_r_auto_awesome', message: `${props.scene.name} is set.` });
    } catch (error) {
        $q.notify({ type: 'negative', message: error.response?.data?.message ?? `Couldn't set ${props.scene.name}. Try again.` });
    } finally {
        setting.value = false;
    }
};

// The click that ends a long press shouldn't set the scene
let suppress_click = false;

const suppress_next_click = () => {
    const release = () => setTimeout(() => (suppress_click = false));

    suppress_click = true;

    // A touch the browser took over ends without a pointerup
    window.addEventListener('pointerup', release, { once: true });
    window.addEventListener('touchend', release, { once: true });
};

// Long press: held still for a moment
const LONG_PRESS_MS = 450;
let press = null;

const end_press = () => {
    clearTimeout(press?.timer);
    press = null;
};

const on_pointerdown = (event) => {
    if (event.button !== 0) {
        return;
    }

    press = {
        x: event.clientX,
        y: event.clientY,
        timer: setTimeout(() => {
            const { x, y } = press;

            end_press();
            suppress_next_click();
            navigator.vibrate?.(10);
            emit('long-press', x, y);
        }, LONG_PRESS_MS),
    };
};

// Moving is not holding still
const on_pointermove = (event) => {
    if (press && Math.hypot(event.clientX - press.x, event.clientY - press.y) > 8) {
        end_press();
    }
};

onBeforeUnmount(end_press);

const on_click = () => {
    if (!suppress_click && !setting.value) {
        set_scene();
    }
};
</script>

<template>
    <button
        type="button"
        class="scene-tile tone-amber"
        :class="{ 'scene-tile--setting': setting }"
        :title="scene.name"
        :aria-label="`Set ${scene.name}`"
        :aria-busy="setting"
        @click="on_click"
        @pointerdown="on_pointerdown"
        @pointermove="on_pointermove"
        @pointerup="end_press"
        @pointercancel="end_press"
        @contextmenu.prevent
    >
        <span class="scene-tile__icon">
            <q-spinner v-if="setting" size="22px" />
            <q-icon v-else name="sym_r_auto_awesome" size="24px" />
        </span>
        <span class="scene-tile__name">{{ scene.name }}</span>
    </button>
</template>

<style scoped>
/* As tall as a device's tile, so they line up in a row */
.scene-tile {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    min-height: 96px;
    padding: 0 16px 0 20px;
    border: 0;
    border-radius: 28px;
    background: var(--md-tile);
    color: var(--md-on-surface);
    font: inherit;
    text-align: left;
    cursor: pointer;
    user-select: none;
    touch-action: pan-y;
    -webkit-tap-highlight-color: transparent;
    -webkit-touch-callout: none;
    transition:
        background-color 0.25s ease,
        color 0.25s ease,
        transform 0.15s cubic-bezier(0.2, 0, 0, 1);
}

.scene-tile:hover {
    background: color-mix(in srgb, var(--md-on-surface) 6%, var(--md-tile));
}

.scene-tile:active {
    transform: scale(0.97);
}

.scene-tile:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

/* Being set: tinted like a device that's on */
.scene-tile--setting {
    background: color-mix(in srgb, var(--tone-container) 45%, var(--md-tile));
    color: var(--tone-on-container);
    cursor: progress;
}

.scene-tile__icon {
    flex: none;
    display: grid;
    place-items: center;
    width: 24px;
    height: 24px;
    color: var(--tone-solid);
}

/* A long name takes two lines */
.scene-tile__name {
    min-width: 0;
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    overflow: hidden;
    overflow-wrap: anywhere;
    font-size: 15px;
    font-weight: 500;
    line-height: 1.3;
}

/* Four to a row on phones: the icon on top, the name under it */
@media (max-width: 599.98px) {
    .scene-tile {
        flex-direction: column;
        align-items: flex-start;
        justify-content: space-between;
        gap: 8px;
        min-height: 112px;
        padding: 14px 12px;
        border-radius: 24px;
    }

    .scene-tile__name {
        font-size: 13px;
    }
}
</style>
