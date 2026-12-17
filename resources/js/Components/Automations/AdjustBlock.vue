<script setup>
// Raises or lowers numbers on some of the home's devices, like a brightness,
// by an amount, from what each device has, each time a block fires into it;
// then fires on. A value stays within its state's bounds: a brightness lowered
// by 10 from 5 is 0. There's a row for each number any of them has: ticked,
// it's lowered (−) or raised (+) by the amount at the row's end. Wired from a
// Loop's Do, it dims a light step by step until it's dark.
import { computed, inject } from 'vue';
import { Handle, Position, useVueFlow } from '@vue-flow/core';
import { useStore } from 'vuex';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';
import DevicesPicker from '@/Components/Automations/DevicesPicker.vue';
import SegmentedButtons from '@/Components/Automations/SegmentedButtons.vue';
import { device_controls } from '@/composables/use_devices';
import { is_adjustable } from '@/composables/use_automations';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { devices: [uuid], by: { brightness: -10 } }: below 0 lowers, above raises
    data: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const SIGNS = [
    { value: -1, label: '−' },
    { value: 1, label: '+' },
];

const store = useStore();
const editable = inject('editable');
const { updateNodeData } = useVueFlow();

const find_device = (uuid) => store.getters['devices/find'](uuid);
const numbers_of = (device) => device_controls(device, store.state.catalog.abilities).filter(is_adjustable);
const has_numbers = (device) => numbers_of(device).length > 0;

const devices = computed(() => props.data.devices.map(find_device).filter(Boolean));

const subtitle = computed(() => {
    if (!devices.value.length) {
        return 'Pick devices';
    }

    return devices.value.length === 1 ? devices.value[0].name : `${devices.value.length} devices`;
});

// The numbers any of them has
const rows = computed(() => {
    const rows = new Map();

    for (const device of devices.value) {
        for (const ability of numbers_of(device)) {
            rows.set(ability.field, ability);
        }
    }

    return [...rows.values()];
});

// Other devices keep only the numbers some of them still have
function pick_devices(uuids) {
    const fields = new Set(
        uuids
            .map(find_device)
            .filter(Boolean)
            .flatMap((device) => numbers_of(device).map((ability) => ability.field)),
    );
    const by = Object.fromEntries(Object.entries(props.data.by).filter(([field]) => fields.has(field)));

    updateNodeData(props.id, { devices: uuids, by }, { replace: true });
}

// From one end of the state to the other at most, e.g. 100 for a brightness
const range_of = (ability) => (ability.min !== undefined && ability.max !== undefined ? ability.max - ability.min : null);

const is_set = (ability) => ability.field in props.data.by;
const sign_of = (ability) => (props.data.by[ability.field] < 0 ? -1 : 1);
const amount_of = (ability) => Math.abs(props.data.by[ability.field]);

const set_by = (ability, by) => updateNodeData(props.id, { by: { ...props.data.by, [ability.field]: by } });

// Ticked, it starts lowering by a tenth of the state's range, e.g. 10 for a brightness
const toggle = (ability, included) => {
    const { [ability.field]: removed, ...rest } = props.data.by;
    const step = Math.max(1, Math.round((range_of(ability) ?? 10) / 10));

    updateNodeData(props.id, { by: included ? { ...rest, [ability.field]: -step } : rest });
};

// A whole number for a whole state, at most the range. While the field is empty, it keeps the last one.
const set_amount = (ability, text) => {
    const typed = ability.type === 'float' ? Number(text) : Math.round(Number(text));
    const amount = Math.min(typed, range_of(ability) ?? typed);

    if (text !== '' && text !== null && amount > 0) {
        set_by(ability, sign_of(ability) * amount);
    }
};
</script>

<template>
    <BlockCard :id="id" title="Adjust" :subtitle="subtitle" icon="sym_r_exposure" tone="blue" :selected="selected">
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="adjust">
            <DevicesPicker
                :model-value="data.devices"
                :allows="has_numbers"
                :disabled="!editable"
                @update:model-value="pick_devices"
            />
        </div>

        <div v-if="rows.length" class="adjust__rows">
            <div v-for="ability in rows" :key="ability.field" class="adjust__row">
                <q-checkbox
                    class="nodrag adjust__name"
                    dense
                    :model-value="is_set(ability)"
                    :label="ability.control.label"
                    :disable="!editable"
                    @update:model-value="toggle(ability, $event)"
                />

                <div v-if="is_set(ability)" class="adjust__by">
                    <SegmentedButtons
                        class="adjust__sign"
                        :options="SIGNS"
                        :model-value="sign_of(ability)"
                        :label="`Lower or raise ${ability.control.label}`"
                        :disabled="!editable"
                        @update:model-value="set_by(ability, $event * amount_of(ability))"
                    />

                    <q-input
                        class="nodrag adjust__amount"
                        type="number"
                        :model-value="amount_of(ability)"
                        min="1"
                        :max="range_of(ability)"
                        :suffix="ability.control.unit"
                        :disable="!editable"
                        :aria-label="`${ability.control.label} by`"
                        outlined
                        dense
                        rounded
                        @update:model-value="set_amount(ability, $event)"
                    />
                </div>
            </div>
        </div>

        <BlockOutput handle="out" name="Then" when="once changed" />
    </BlockCard>
</template>

<style scoped>
.adjust {
    padding: 4px 16px 8px;
}

.adjust__rows {
    padding: 0 16px 4px;
}

/* All the same height, ticked or not */
.adjust__row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    height: 48px;
}

.adjust__name {
    min-width: 0;
}

.adjust__by {
    display: flex;
    align-items: center;
    gap: 4px;
}

.adjust__sign {
    width: 64px;
}

.adjust__amount {
    width: 76px;
}
</style>
