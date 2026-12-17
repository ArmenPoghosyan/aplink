<script setup>
// Sets a device's states on an automation's board, each time a block fires
// into it, then fires on. It picks the device itself, then which of its
// states to set (on or off, brightness, colour, effect...) and to what.
import { computed, inject } from 'vue';
import { Handle, Position, useVueFlow } from '@vue-flow/core';
import { useStore } from 'vuex';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import ValueInput from '@/Components/Automations/ValueInput.vue';
import { device_controls } from '@/composables/use_devices';
import { starting_value } from '@/composables/use_automations';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { device: uuid, state: { on: true, brightness: 50 } }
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
const editable = inject('editable');
// The automation's home, whose devices it can set
const home_uuid = inject('home_uuid');
const { updateNodeData } = useVueFlow();

// Only devices that can be commanded, not sensors
const device_options = computed(() =>
    store.getters['devices/in_home'](home_uuid.value)
        .filter((device) => !device.is_passive)
        .map((device) => ({ value: device.uuid, label: device.name })),
);

const device = computed(() => store.getters['devices/find'](props.data.device));

// The states that can be set: not what a sensor measures
const abilities = computed(() =>
    device.value
        ? device_controls(device.value, store.state.catalog.abilities).filter(
              (ability) => ability.control.type !== 'reading',
          )
        : [],
);

const pick_device = (uuid) => updateNodeData(props.id, { device: uuid, state: {} });

const is_set = (ability) => ability.field in props.data.state;

const set_value = (ability, value) => updateNodeData(props.id, { state: { ...props.data.state, [ability.field]: value } });

const toggle_state = (ability, included) => {
    const { [ability.field]: removed, ...rest } = props.data.state;

    updateNodeData(props.id, {
        state: included ? { ...rest, [ability.field]: starting_value(device.value, ability) } : rest,
    });
};
</script>

<template>
    <BlockCard :id="id" title="Set State" :subtitle="device?.name ?? 'Pick a device'" icon="sym_r_bolt" tone="blue" :selected="selected">
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="set-state">
            <q-select
                class="nodrag"
                :model-value="data.device"
                :options="device_options"
                :disable="!editable"
                label="Device"
                outlined
                dense
                rounded
                emit-value
                map-options
                options-dense
                @update:model-value="pick_device"
            />

            <div v-if="data.device && !device" class="text-body2 text-muted">This device isn't in the home anymore.</div>

            <div v-for="ability in abilities" :key="ability.field" class="set-state__row">
                <q-checkbox
                    class="nodrag"
                    dense
                    :model-value="is_set(ability)"
                    :label="ability.control.label"
                    :disable="!editable"
                    @update:model-value="toggle_state(ability, $event)"
                />

                <ValueInput
                    v-if="is_set(ability)"
                    :device="device"
                    :ability="ability"
                    :model-value="data.state[ability.field]"
                    :disabled="!editable"
                    @update:model-value="set_value(ability, $event)"
                />
            </div>
        </div>

        <BlockOutput handle="out" name="Then" when="once set" />
    </BlockCard>
</template>

<style scoped>
.set-state {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 4px 16px 8px;
}

.set-state__row {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
</style>
