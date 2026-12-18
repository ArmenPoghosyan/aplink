<script setup>
// A scene as a tile among the devices on the dashboard, as big as a device's:
// tapping it sets the scene, running its board as the devices are now. While
// its Sleeps or Loops are at work, it's tinted and has a Stop, which puts its
// devices back as they were. Holding it still is a `long-press`, which picks it
// up to move it, for those who arrange the home. Its menu is on the Automations page.
import { computed, ref } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import { use_long_press } from '@/composables/use_long_press';
import { is_at_work, use_stop_scene } from '@/composables/use_scenes';

const props = defineProps({
    scene: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['long-press']);

const $q = useQuasar();
const store = useStore();

const at_work = computed(() => is_at_work(props.scene));
const { stopping, stop } = use_stop_scene();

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

const { press_handlers, was_long_press } = use_long_press((x, y) => emit('long-press', x, y));

const on_click = () => {
    if (!was_long_press() && !setting.value) {
        set_scene();
    }
};
</script>

<template>
    <div
        class="scene-tile tone-amber"
        :class="{ 'scene-tile--busy': setting || at_work }"
        v-on="press_handlers"
        @contextmenu.prevent
    >
        <button
            type="button"
            class="scene-tile__main"
            :title="scene.name"
            :aria-label="`Set ${scene.name}`"
            :aria-busy="setting"
            @click="on_click"
        >
            <span class="scene-tile__icon">
                <q-spinner v-if="setting" size="26px" />
                <q-icon v-else name="sym_r_auto_awesome" size="28px" />
            </span>
            <span class="scene-tile__name ellipsis">{{ scene.name }}</span>
        </button>

        <button
            v-if="at_work"
            type="button"
            class="scene-tile__stop"
            :aria-label="`Stop ${scene.name}`"
            :disabled="stopping === scene.uuid"
            @click="stop(scene)"
            @pointerdown.stop
        >
            <q-spinner v-if="stopping === scene.uuid" size="20px" />
            <q-icon v-else name="sym_r_stop" size="24px" />
            <q-tooltip>Stop, and put its devices back as they were</q-tooltip>
        </button>
    </div>
</template>

<style scoped>
/* The same size and shape as a device's tile */
.scene-tile {
    position: relative;
    display: flex;
    align-items: center;
    height: 100%;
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

/* Being set, or at work: tinted like a device that's on */
.scene-tile--busy {
    background: color-mix(in srgb, var(--tone-container) 45%, var(--md-tile));
    color: var(--tone-on-container);
}

.scene-tile__main {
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

.scene-tile__name {
    min-width: 0;
    font-size: 16px;
    font-weight: 500;
    line-height: 1.3;
}

/* Like a device's arrow */
.scene-tile__stop {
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

.scene-tile__stop:hover {
    box-shadow: 0 0 0 4px color-mix(in srgb, var(--md-surface) 50%, transparent);
}

.scene-tile__stop:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

@media (max-width: 599.98px) {
    .scene-tile {
        border-radius: 28px;
    }
}

/* As much as fits its place on the grid, as a device's tile (DeviceTile.vue) */

/* Narrow, or tall: the icon and the Stop on top, the name under them */
@container tile (max-width: 279px) or (min-height: 160px) {
    .scene-tile {
        align-items: stretch;
    }

    .scene-tile__main {
        flex-direction: column;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 16px;
    }

    .scene-tile__name {
        max-width: 100%;
        font-size: 15px;
    }

    .scene-tile__stop {
        position: absolute;
        top: 12px;
        right: 12px;
        width: 36px;
        height: 36px;
        margin: 0;
    }
}

/* Three cells tall or more: all of it bigger. q-icon's size is set inline. */
@container tile (min-height: 160px) {
    .scene-tile__main {
        padding: 20px;
    }

    .scene-tile__icon {
        width: 36px;
        height: 36px;
    }

    .scene-tile__icon .q-icon {
        font-size: 36px !important;
    }

    .scene-tile__name {
        font-size: 18px;
    }

    .scene-tile__stop {
        top: 16px;
        right: 16px;
    }
}

/* A cell wide: the icon over the name, no room for the Stop */
@container tile (max-width: 120px) {
    .scene-tile__main {
        gap: 8px;
        padding: 12px;
    }

    .scene-tile__stop {
        display: none;
    }
}

/* A cell tall: the icon beside the name, and the Stop at the end where it fits */
@container tile (max-height: 64px) {
    .scene-tile {
        align-items: center;
    }

    .scene-tile__main {
        flex-direction: row;
        align-items: center;
        justify-content: flex-start;
        gap: 12px;
        padding: 0 12px 0 16px;
    }

    .scene-tile__icon {
        width: 24px;
        height: 24px;
    }

    .scene-tile__icon .q-icon {
        font-size: 24px !important;
    }

    .scene-tile__stop {
        position: relative;
        top: auto;
        right: auto;
        width: 32px;
        height: 32px;
        margin-right: 12px;
    }
}

@container tile (max-height: 64px) and (max-width: 219px) {
    .scene-tile__stop {
        display: none;
    }
}

/* A cell alone: the icon */
@container tile (max-height: 64px) and (max-width: 120px) {
    .scene-tile__main {
        justify-content: center;
        padding: 0;
    }

    .scene-tile__name {
        display: none;
    }
}
</style>
