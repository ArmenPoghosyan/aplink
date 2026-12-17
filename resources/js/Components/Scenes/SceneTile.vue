<script setup>
// A scene as a wide tile among the devices on the dashboard: tapping it sets
// the scene, running its board as the devices are now. Holding it still is a
// `long-press`, which picks it up to move it, for those who arrange the home.
// They also get its menu.
import { computed, onBeforeUnmount, ref } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import SceneMenu from '@/Components/Scenes/SceneMenu.vue';

const props = defineProps({
    scene: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['long-press']);

const $q = useQuasar();
const store = useStore();

const can_manage = computed(() => Boolean(store.getters['homes/find'](props.scene.home_uuid)?.can_manage));

// e.g. "Scene · 3 devices · 1 offline"
const caption = computed(() => {
    const devices = store.getters['automations/devices_of'](props.scene);
    const offline = devices.filter((device) => !device.is_online).length;

    return ['Scene', `${devices.length} device${devices.length === 1 ? '' : 's'}`, offline ? `${offline} offline` : null]
        .filter(Boolean)
        .join(' · ');
});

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

const on_main_click = () => {
    if (!suppress_click && !setting.value) {
        set_scene();
    }
};
</script>

<template>
    <div
        class="scene-tile tone-amber"
        :class="{ 'scene-tile--setting': setting }"
        @pointerdown="on_pointerdown"
        @pointermove="on_pointermove"
        @pointerup="end_press"
        @pointercancel="end_press"
        @contextmenu.prevent
    >
        <button type="button" class="scene-tile__main" :aria-label="`Set ${scene.name}`" :aria-busy="setting" @click="on_main_click">
            <span class="scene-tile__icon">
                <q-spinner v-if="setting" size="26px" />
                <q-icon v-else name="sym_r_auto_awesome" size="28px" />
            </span>
            <span class="scene-tile__text">
                <span class="scene-tile__name ellipsis">{{ scene.name }}</span>
                <span class="scene-tile__caption ellipsis">{{ caption }}</span>
            </span>
        </button>

        <button v-if="can_manage" type="button" class="scene-tile__more" :aria-label="`More for ${scene.name}`" @pointerdown.stop>
            <q-icon name="sym_r_more_vert" size="24px" />
            <SceneMenu :scene="scene" />
        </button>
    </div>
</template>

<style scoped>
/* The same size and shape as a device's tile, so they line up in a room */
.scene-tile {
    position: relative;
    display: flex;
    align-items: center;
    min-height: 96px;
    border-radius: 36px;
    background: var(--md-tile);
    color: var(--md-on-surface);
    overflow: hidden;
    user-select: none;
    touch-action: pan-y;
    -webkit-tap-highlight-color: transparent;
    -webkit-touch-callout: none;
    transition:
        background-color 0.25s ease,
        color 0.25s ease,
        transform 0.15s cubic-bezier(0.2, 0, 0, 1);
}

.scene-tile:active {
    transform: scale(0.98);
}

/* Being set: tinted like a device that's on */
.scene-tile--setting {
    background: color-mix(in srgb, var(--tone-container) 45%, var(--md-tile));
    color: var(--tone-on-container);
}

.scene-tile__main {
    position: relative;
    flex: 1;
    min-width: 0;
    align-self: stretch;
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 0 12px 0 24px;
    border: 0;
    border-radius: inherit;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.scene-tile__main:hover {
    background: color-mix(in srgb, currentColor 6%, transparent);
}

.scene-tile__main:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.scene-tile__icon {
    flex: none;
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    color: var(--tone-solid);
}

.scene-tile__text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.scene-tile__name {
    font-size: 16px;
    font-weight: 500;
    line-height: 1.3;
}

.scene-tile__caption {
    margin-top: 2px;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.3;
    opacity: 0.8;
}

.scene-tile__more {
    position: relative;
    flex: none;
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    margin-right: 20px;
    border: 0;
    border-radius: 50%;
    background: var(--md-surface);
    color: var(--md-on-surface);
    cursor: pointer;
    transition: box-shadow 0.2s ease;
}

.scene-tile__more:hover {
    box-shadow: 0 0 0 4px color-mix(in srgb, var(--md-surface) 50%, transparent);
}

.scene-tile__more:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

/* Two to a row on phones: the icon and the menu on top, the name under them */
@media (max-width: 599.98px) {
    .scene-tile {
        align-items: stretch;
        min-height: 112px;
        border-radius: 28px;
    }

    .scene-tile__main {
        flex-direction: column;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 16px;
    }

    .scene-tile__text {
        max-width: 100%;
    }

    .scene-tile__name {
        font-size: 15px;
    }

    .scene-tile__caption {
        font-size: 13px;
    }

    .scene-tile__more {
        position: absolute;
        top: 12px;
        right: 12px;
        width: 36px;
        height: 36px;
        margin: 0;
    }
}
</style>
