<script setup>
// A device on an automation's board. Each of its states, with the value it has
// now and its kind, is an output to wire into a condition.
import { computed } from 'vue';
import { Handle, Position } from '@vue-flow/core';
import { useStore } from 'vuex';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import { device_controls, tone_of, value_text } from '@/composables/use_devices';
import { value_type } from '@/composables/use_automations';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { device: uuid }
    data: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const store = useStore();

const device = computed(() => store.getters['devices/find'](props.data.device));
const device_type = computed(() => device.value && store.getters['catalog/type_of'](device.value));
const states = computed(() => (device.value ? device_controls(device.value, store.state.catalog.abilities) : []));

const room_name = computed(() => store.getters['homes/find_room'](device.value?.room_uuid)?.name ?? '');
</script>

<template>
    <BlockCard
        :id="id"
        :title="device?.name ?? 'Removed device'"
        :subtitle="device ? (device.is_online ? room_name : 'Offline') : 'Not in this home anymore'"
        :icon="device_type?.icon ?? 'sym_r_device_unknown'"
        :tone="device ? tone_of(device, device_type) : 'slate'"
        :selected="selected"
    >
        <div v-for="ability in states" :key="ability.field" class="block-state">
            <span class="col ellipsis">{{ ability.control.label ?? ability.field }}</span>
            <span class="block-state__value">{{ value_text(device, ability, device.state[ability.field]) }}</span>
            <span class="block-state__type">{{ value_type(ability) }}</span>

            <Handle :id="ability.field" type="source" :position="Position.Right" />
        </div>
    </BlockCard>
</template>

<style scoped>
.block-state {
    position: relative;
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 36px;
    padding: 0 20px 0 16px;
    font-size: 14px;
}

.block-state__value {
    max-width: 96px;
    overflow: hidden;
    font-weight: 500;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.block-state__type {
    flex: none;
    padding: 1px 8px;
    border-radius: 8px;
    background: var(--md-surface-container-high);
    color: var(--md-on-surface-variant);
    font-family: ui-monospace, monospace;
    font-size: 11px;
}
</style>
