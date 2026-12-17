<script setup>
// Sets the same states on some of the home's devices, each time a block fires
// into it, then fires on. Each device takes the states it has. It starts with
// none: Add a state lists those any of them has (on or off, brightness, colour,
// effect...), and each one added is a row with the value it's set to. Current
// state, the camera in its header, fills in all of them as the devices are now,
// to set them back so later.
import { computed, inject } from 'vue';
import { Handle, Position, useVueFlow } from '@vue-flow/core';
import { useStore } from 'vuex';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import DevicesPicker from '@/Components/Automations/DevicesPicker.vue';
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
const { updateNodeData } = useVueFlow();

const find_device = (uuid) => store.getters['devices/find'](uuid);
const settable = (device) =>
    device_controls(device, store.state.catalog.abilities).filter((ability) => ability.control.type !== 'reading');

// Saved before a block could take more devices, it has one device instead
const picked = computed(() => props.data.devices ?? (props.data.device ? [props.data.device] : []));
const devices = computed(() => picked.value.map(find_device).filter(Boolean));

const subtitle = computed(() => {
    if (!devices.value.length) {
        return 'Pick devices';
    }

    return devices.value.length === 1 ? devices.value[0].name : `${devices.value.length} devices`;
});

// The states any of them has, each with the first device that has it, whose
// settings its value is picked from
const states = computed(() => {
    const states = new Map();

    for (const device of devices.value) {
        for (const ability of settable(device)) {
            if (!states.has(ability.field)) {
                states.set(ability.field, { device, ability });
            }
        }
    }

    return [...states.values()];
});

const is_set = (ability) => ability.field in props.data.state;

// Those it sets, in the order the devices have them, and those it can add
const rows = computed(() => states.value.filter(({ ability }) => is_set(ability)));
const addable = computed(() => states.value.filter(({ ability }) => !is_set(ability)));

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

const set_value = (ability, value) => updateNodeData(props.id, { state: { ...props.data.state, [ability.field]: value } });

// Added, a state starts at what the device has now
const add_state = (device, ability) => set_value(ability, starting_value(device, ability));

// Every state, as the device that has it is now
const fill_current = () =>
    updateNodeData(props.id, {
        state: Object.fromEntries(states.value.map(({ device, ability }) => [ability.field, starting_value(device, ability)])),
    });

const remove_state = (ability) => {
    const { [ability.field]: removed, ...rest } = props.data.state;

    updateNodeData(props.id, { state: rest });
};
</script>

<template>
    <BlockCard :id="id" title="Set State" :subtitle="subtitle" icon="sym_r_bolt" tone="blue" :selected="selected">
        <template v-if="editable && states.length" #actions>
            <q-btn
                class="nodrag"
                flat
                round
                dense
                size="sm"
                icon="sym_r_photo_camera"
                aria-label="Current state"
                @click="fill_current"
            >
                <q-tooltip>Current state: fill in every state as the devices are now</q-tooltip>
            </q-btn>
        </template>

        <Handle id="in" type="target" :position="Position.Left" />

        <div class="set-state">
            <DevicesPicker :model-value="picked" :disabled="!editable" @update:model-value="pick_devices" />
        </div>

        <div v-if="rows.length" class="set-state__rows">
            <div v-for="{ device, ability } in rows" :key="ability.field" class="set-state__row">
                <span class="set-state__name">{{ ability.control.label }}</span>

                <ValueInput
                    compact
                    :device="device"
                    :ability="ability"
                    :model-value="data.state[ability.field]"
                    :disabled="!editable"
                    @update:model-value="set_value(ability, $event)"
                />

                <q-btn
                    v-if="editable"
                    class="nodrag"
                    flat
                    round
                    dense
                    size="sm"
                    icon="sym_r_close"
                    :aria-label="`Don't set ${ability.control.label}`"
                    @click="remove_state(ability)"
                />
            </div>
        </div>

        <div v-if="editable && addable.length" class="set-state__add">
            <q-btn class="nodrag" flat rounded dense no-caps icon="sym_r_add" label="Add a state">
                <q-menu anchor="bottom left" self="top left">
                    <q-list dense>
                        <q-item
                            v-for="{ device, ability } in addable"
                            :key="ability.field"
                            v-close-popup
                            clickable
                            @click="add_state(device, ability)"
                        >
                            <q-item-section>{{ ability.control.label }}</q-item-section>
                        </q-item>
                    </q-list>
                </q-menu>
            </q-btn>
        </div>

        <BlockOutput handle="out" name="Then" when="once set" />
    </BlockCard>
</template>

<style scoped>
.set-state {
    padding: 4px 16px 8px;
}

.set-state__rows {
    padding: 0 16px 4px;
}

/* All the same height, whatever their value is picked with */
.set-state__row {
    display: flex;
    align-items: center;
    gap: 8px;
    height: 48px;
}

/* Pushes the value and the remove button to the row's end */
.set-state__name {
    flex: 1;
    min-width: 0;
    font-size: 14px;
}

.set-state__add {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    padding: 0 12px;
}
</style>
