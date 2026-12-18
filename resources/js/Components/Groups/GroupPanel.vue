<script setup>
// An open group on the dashboard, as wide as the room: its name and what's in
// it, which the page puts in the default slot. Its header switches its devices
// on and off together, has its menu for those who arrange the home, and closes
// it (`close`). Holding the header still is a `long-press`, which picks the
// group up to move it.
import { computed } from 'vue';
import GroupMenu from '@/Components/Groups/GroupMenu.vue';
import SwitchAll from '@/Components/Homes/SwitchAll.vue';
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
    can_manage: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close', 'edit', 'long-press']);

const devices = computed(() => props.items.filter((item) => !item.is_scene));

const { press_handlers } = use_long_press((x, y) => emit('long-press', x, y));
</script>

<template>
    <div class="group-panel tone-violet">
        <header class="group-panel__header" v-on="press_handlers" @contextmenu.prevent>
            <span class="group-panel__icon">
                <q-icon name="sym_r_folder_open" size="22px" />
            </span>
            <h3 class="group-panel__name ellipsis">{{ group.name }}</h3>

            <SwitchAll :devices="devices" class="gt-xs" />

            <q-btn v-if="can_manage" flat round icon="sym_r_more_vert" :aria-label="`${group.name} menu`" @pointerdown.stop>
                <GroupMenu :group="group" @edit="emit('edit')" />
            </q-btn>
            <q-btn flat round icon="sym_r_expand_less" :aria-label="`Close ${group.name}`" @click="emit('close')" @pointerdown.stop />
        </header>

        <!-- On phones, under the name -->
        <SwitchAll :devices="devices" class="xs q-mb-sm" />

        <slot v-if="items.length" />
        <div v-else class="group-panel__empty">
            Nothing in it yet.
            <template v-if="can_manage">Drop a device or a scene on it, or edit it, to add some.</template>
        </div>
    </div>
</template>

<style scoped>
.group-panel {
    padding: 12px 16px 16px;
    border-radius: 36px;
    background: var(--md-surface-container-low);
    box-shadow: inset 0 0 0 1px var(--md-outline-variant);
}

.group-panel__header {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 48px;
    margin-bottom: 8px;
    padding-left: 4px;
    user-select: none;
    touch-action: pan-y;
    -webkit-touch-callout: none;
}

.group-panel__icon {
    flex: none;
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: var(--tone-container);
    color: var(--tone-on-container);
}

.group-panel__name {
    flex: 1;
    min-width: 0;
    margin: 0 0 0 4px;
    font-size: 16px;
    font-weight: 500;
    line-height: 1.4;
}

.group-panel__empty {
    padding: 20px;
    border: 1px dashed var(--md-outline-variant);
    border-radius: 28px;
    color: var(--md-on-surface-variant);
    text-align: center;
}

@media (max-width: 599.98px) {
    .group-panel {
        padding: 8px 12px 12px;
        border-radius: 28px;
    }
}
</style>
