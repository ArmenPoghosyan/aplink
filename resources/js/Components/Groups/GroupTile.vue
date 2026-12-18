<script setup>
// A group as a tile among the devices on the dashboard: its name, how many of
// its devices are on, and what's in it. Tapping it opens its panel under it,
// or closes it again (`open`). Holding it still is a `long-press`, which picks
// it up to move it, for those who arrange the home.
import { computed } from 'vue';
import { useStore } from 'vuex';
import { is_on } from '@/composables/use_devices';
import { use_long_press } from '@/composables/use_long_press';

const props = defineProps({
    group: {
        type: Object,
        required: true,
    },
    // Its devices and scenes
    items: {
        type: Array,
        required: true,
    },
    // Its panel is open under it
    open: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['open', 'long-press']);

const store = useStore();

const abilities = computed(() => store.state.catalog.abilities);

const devices = computed(() => props.items.filter((item) => !item.is_scene));
const scene_count = computed(() => props.items.length - devices.value.length);
const on_count = computed(() => devices.value.filter((device) => device.is_online && is_on(device, abilities.value)).length);

const count_text = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

// e.g. "2 on · 3 devices · 1 scene"
const caption = computed(() => {
    if (!props.items.length) {
        return 'Empty';
    }

    return [
        on_count.value ? `${on_count.value} on` : null,
        devices.value.length ? count_text(devices.value.length, 'device') : null,
        scene_count.value ? count_text(scene_count.value, 'scene') : null,
    ]
        .filter(Boolean)
        .join(' · ');
});

const { press_handlers, was_long_press } = use_long_press((x, y) => emit('long-press', x, y));

const on_click = () => {
    if (!was_long_press()) {
        emit('open');
    }
};
</script>

<template>
    <div
        class="group-tile tone-violet"
        :class="{ 'group-tile--on': on_count }"
        v-on="press_handlers"
        @contextmenu.prevent
    >
        <button
            type="button"
            class="group-tile__main"
            :aria-label="`${open ? 'Close' : 'Open'} ${group.name}`"
            :aria-expanded="open"
            @click="on_click"
        >
            <q-icon name="sym_r_folder" size="28px" class="group-tile__icon" />
            <span class="group-tile__text">
                <span class="group-tile__name ellipsis">{{ group.name }}</span>
                <span class="group-tile__caption ellipsis">{{ caption }}</span>
            </span>
            <span class="group-tile__open" aria-hidden="true">
                <q-icon :name="open ? 'sym_r_expand_less' : 'sym_r_expand_more'" size="24px" />
            </span>
        </button>
    </div>
</template>

<style scoped>
/* The same size and shape as a device's tile */
.group-tile {
    position: relative;
    display: flex;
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

.group-tile:active {
    transform: scale(0.98);
}

/* Some of its devices are on: tinted like a device that's on */
.group-tile--on {
    background: color-mix(in srgb, var(--tone-container) 45%, var(--md-tile));
    color: var(--tone-on-container);
}

.group-tile__main {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 0 20px 0 24px;
    border: 0;
    border-radius: inherit;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.group-tile__main:hover {
    background: color-mix(in srgb, currentColor 6%, transparent);
}

.group-tile__main:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.group-tile__icon {
    flex: none;
    color: var(--tone-solid);
}

.group-tile__text {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.group-tile__name {
    font-size: 16px;
    font-weight: 500;
    line-height: 1.3;
}

.group-tile__caption {
    margin-top: 2px;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.3;
    opacity: 0.8;
}

/* Like a device's arrow */
.group-tile__open {
    flex: none;
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--md-surface);
    color: var(--md-on-surface);
}

@media (max-width: 599.98px) {
    .group-tile {
        border-radius: 28px;
    }
}

/* As much as fits its place on the grid, as a device's tile (DeviceTile.vue) */

/* Narrow, or tall: the icon and the arrow on top, the name under them */
@container tile (max-width: 279px) or (min-height: 160px) {
    .group-tile__main {
        position: relative;
        flex-direction: column;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 16px;
    }

    .group-tile__text {
        flex: none;
        max-width: 100%;
    }

    .group-tile__name {
        font-size: 15px;
    }

    .group-tile__caption {
        font-size: 13px;
    }

    .group-tile__open {
        position: absolute;
        top: 12px;
        right: 12px;
        width: 36px;
        height: 36px;
    }
}

/* Three cells tall or more: all of it bigger. q-icon's size is set inline. */
@container tile (min-height: 160px) {
    .group-tile__main {
        padding: 20px;
    }

    .group-tile__icon {
        font-size: 36px !important;
    }

    .group-tile__name {
        font-size: 18px;
    }

    .group-tile__caption {
        font-size: 15px;
    }

    .group-tile__open {
        top: 16px;
        right: 16px;
    }
}

/* A cell wide: the icon over the name, no room for the arrow */
@container tile (max-width: 120px) {
    .group-tile__main {
        gap: 8px;
        padding: 12px;
    }

    .group-tile__open {
        display: none;
    }
}

/* A cell tall: the icon beside the name, and the arrow at the end where it fits */
@container tile (max-height: 64px) {
    .group-tile__main {
        flex-direction: row;
        align-items: center;
        justify-content: flex-start;
        gap: 12px;
        padding: 0 12px 0 16px;
    }

    .group-tile__icon {
        font-size: 24px !important;
    }

    .group-tile__text {
        flex: 1;
    }

    .group-tile__open {
        position: relative;
        top: auto;
        right: auto;
        width: 32px;
        height: 32px;
    }
}

@container tile (max-height: 64px) and (max-width: 219px) {
    .group-tile__open {
        display: none;
    }
}

/* A cell alone: the icon */
@container tile (max-height: 64px) and (max-width: 120px) {
    .group-tile__main {
        justify-content: center;
        padding: 0;
    }

    .group-tile__text {
        display: none;
    }
}
</style>
