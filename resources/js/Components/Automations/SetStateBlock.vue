<script setup>
// Sets the same states on some of the home's devices, each time a block fires
// into it, then fires on. Each device takes the states it has. There's a row
// for each state any of them has (on or off, brightness, colour, effect...):
// ticked, the state is set to the value at the row's end. The rows keep their
// height, so ticking one doesn't make the block grow.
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
    // { devices: [uuid], state: { on: true, brightness: 50 } }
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

const find_device = (uuid) => store.getters['devices/find'](uuid);
const settable = (device) =>
    device_controls(device, store.state.catalog.abilities).filter((ability) => ability.control.type !== 'reading');

// Only devices that can be commanded, not sensors, each with its room
const device_options = computed(() =>
    store.getters['devices/in_home'](home_uuid.value)
        .filter((device) => !device.is_passive)
        .map((device) => ({
            value: device.uuid,
            label: device.name,
            room: store.getters['homes/find_room'](device.room_uuid)?.name ?? 'Not in a room',
        })),
);

// Saved before a block could take more devices, it has one device instead
const picked = computed(() => props.data.devices ?? (props.data.device ? [props.data.device] : []));
const devices = computed(() => picked.value.map(find_device).filter(Boolean));
const missing = computed(() => picked.value.length - devices.value.length);

const subtitle = computed(() => {
    if (!devices.value.length) {
        return 'Pick devices';
    }

    return devices.value.length === 1 ? devices.value[0].name : `${devices.value.length} devices`;
});

// The states any of them has, each with the first device that has it, whose
// settings its value is picked from
const rows = computed(() => {
    const rows = new Map();

    for (const device of devices.value) {
        for (const ability of settable(device)) {
            if (!rows.has(ability.field)) {
                rows.set(ability.field, { device, ability });
            }
        }
    }

    return [...rows.values()];
});

// Other devices keep only the states some of them still have
function pick_devices(uuids) {
    const fields = new Set(
        uuids
            .map(find_device)
            .filter(Boolean)
            .flatMap((device) => settable(device).map((ability) => ability.field)),
    );
    const state = Object.fromEntries(Object.entries(props.data.state).filter(([field]) => fields.has(field)));

    updateNodeData(props.id, { devices: uuids, state }, { replace: true });
}

const is_set = (ability) => ability.field in props.data.state;

const set_value = (ability, value) => updateNodeData(props.id, { state: { ...props.data.state, [ability.field]: value } });

const toggle_state = (device, ability, included) => {
    const { [ability.field]: removed, ...rest } = props.data.state;

    updateNodeData(props.id, {
        state: included ? { ...rest, [ability.field]: starting_value(device, ability) } : rest,
    });
};
</script>

<template>
    <BlockCard :id="id" title="Set State" :subtitle="subtitle" icon="sym_r_bolt" tone="blue" :selected="selected">
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="set-state">
            <q-select
                class="nodrag"
                :model-value="picked"
                :options="device_options"
                :display-value="devices.map((device) => device.name).join(', ')"
                :disable="!editable"
                label="Devices"
                multiple
                outlined
                dense
                rounded
                emit-value
                map-options
                options-dense
                @update:model-value="pick_devices"
            >
                <template #option="{ itemProps, opt, selected }">
                    <q-item v-bind="itemProps">
                        <q-item-section side>
                            <q-checkbox dense :model-value="selected" tabindex="-1" />
                        </q-item-section>
                        <q-item-section>
                            <q-item-label>{{ opt.label }}</q-item-label>
                            <q-item-label caption>{{ opt.room }}</q-item-label>
                        </q-item-section>
                    </q-item>
                </template>
            </q-select>

            <div v-if="missing" class="text-body2 text-muted">
                {{ missing === 1 ? 'A device' : `${missing} devices` }} left the home.
            </div>
        </div>

        <div v-if="rows.length" class="set-state__rows">
            <div v-for="{ device, ability } in rows" :key="ability.field" class="set-state__row">
                <q-checkbox
                    class="nodrag"
                    dense
                    :model-value="is_set(ability)"
                    :label="ability.control.label"
                    :disable="!editable"
                    @update:model-value="toggle_state(device, ability, $event)"
                />

                <ValueInput
                    v-if="is_set(ability)"
                    compact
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
    gap: 8px;
    padding: 4px 16px 8px;
}

.set-state__rows {
    padding: 0 16px 4px;
}

/* All the same height, ticked or not */
.set-state__row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    height: 48px;
}
</style>
