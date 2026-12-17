<script setup>
// Changes states of some of the home's devices from what each device has, each
// time a block fires into it; then fires on. A number (a brightness) is lowered
// (−) or raised (+) by an amount, and stays within its bounds: a brightness
// lowered by 10 from 5 is 0. An on and off (power) is toggled: each device goes
// the other way from where it is. It starts with no changes: Add a change lists
// what any of the devices has, and each one added is a row. Wired from a Loop's
// Do, it dims a light step by step, or makes it blink.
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
    // { devices: [uuid], by: { brightness: -10 }, toggle: ['on_off'] }: below 0 lowers, above raises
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
const changeable = (device) => device_controls(device, store.state.catalog.abilities).filter(is_adjustable);
const has_changeable = (device) => changeable(device).length > 0;

const is_toggle = (ability) => ability.control.type === 'toggle';

// Saved before it could toggle, it has no toggle
const toggled = computed(() => props.data.toggle ?? []);

const devices = computed(() => props.data.devices.map(find_device).filter(Boolean));

const subtitle = computed(() => {
    if (!devices.value.length) {
        return 'Pick devices';
    }

    return devices.value.length === 1 ? devices.value[0].name : `${devices.value.length} devices`;
});

// What any of them has that can change, in the order the devices have it
const changes = computed(() => {
    const changes = new Map();

    for (const device of devices.value) {
        for (const ability of changeable(device)) {
            changes.set(ability.field, ability);
        }
    }

    return [...changes.values()];
});

const is_set = (ability) => (is_toggle(ability) ? toggled.value.includes(ability.field) : ability.field in props.data.by);

// Those it makes, and those it can add
const rows = computed(() => changes.value.filter(is_set));
const addable = computed(() => changes.value.filter((ability) => !is_set(ability)));

// Other devices keep only the changes some of them can still make
function pick_devices(uuids) {
    const fields = new Set(
        uuids
            .map(find_device)
            .filter(Boolean)
            .flatMap((device) => changeable(device).map((ability) => ability.field)),
    );
    const by = Object.fromEntries(Object.entries(props.data.by).filter(([field]) => fields.has(field)));
    const toggle = toggled.value.filter((field) => fields.has(field));

    updateNodeData(props.id, { devices: uuids, by, toggle }, { replace: true });
}

// From one end of the state to the other at most, e.g. 100 for a brightness
const range_of = (ability) => (ability.min !== undefined && ability.max !== undefined ? ability.max - ability.min : null);

const sign_of = (ability) => (props.data.by[ability.field] < 0 ? -1 : 1);
const amount_of = (ability) => Math.abs(props.data.by[ability.field]);

const set_by = (ability, by) => updateNodeData(props.id, { by: { ...props.data.by, [ability.field]: by } });

// A number added starts lowering by a tenth of its range, e.g. 10 for a brightness
function add_change(ability) {
    if (is_toggle(ability)) {
        updateNodeData(props.id, { toggle: [...toggled.value, ability.field] });
    } else {
        set_by(ability, -Math.max(1, Math.round((range_of(ability) ?? 10) / 10)));
    }
}

function remove_change(ability) {
    if (is_toggle(ability)) {
        updateNodeData(props.id, { toggle: toggled.value.filter((field) => field !== ability.field) });
    } else {
        const { [ability.field]: removed, ...rest } = props.data.by;

        updateNodeData(props.id, { by: rest });
    }
}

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
                :allows="has_changeable"
                :disabled="!editable"
                @update:model-value="pick_devices"
            />
        </div>

        <!-- The same height each, whatever the change -->
        <div v-if="rows.length" class="adjust__rows">
            <div v-for="ability in rows" :key="ability.field" class="adjust__row">
                <span class="adjust__name">{{ ability.control.label }}</span>

                <span v-if="is_toggle(ability)" class="adjust__toggle">
                    <q-icon name="sym_r_sync_alt" size="18px" />
                    Toggle
                </span>

                <div v-else class="adjust__by">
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

                <q-btn
                    v-if="editable"
                    class="nodrag"
                    flat
                    round
                    dense
                    size="sm"
                    icon="sym_r_close"
                    :aria-label="`Don't change ${ability.control.label}`"
                    @click="remove_change(ability)"
                />
            </div>
        </div>

        <div v-if="editable && addable.length" class="adjust__add">
            <q-btn class="nodrag" flat rounded dense no-caps icon="sym_r_add" label="Add a change">
                <q-menu anchor="bottom left" self="top left">
                    <q-list dense>
                        <q-item v-for="ability in addable" :key="ability.field" v-close-popup clickable @click="add_change(ability)">
                            <q-item-section>
                                <q-item-label>{{ ability.control.label }}</q-item-label>
                                <q-item-label caption>{{ is_toggle(ability) ? 'Toggle on and off' : 'Raise or lower' }}</q-item-label>
                            </q-item-section>
                        </q-item>
                    </q-list>
                </q-menu>
            </q-btn>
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

.adjust__row {
    display: flex;
    align-items: center;
    gap: 8px;
    height: 48px;
}

/* Pushes the change and the remove button to the row's end */
.adjust__name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    font-size: 14px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.adjust__toggle {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 14px;
    font-weight: 500;
}

.adjust__by {
    display: flex;
    align-items: center;
    gap: 4px;
}

.adjust__sign {
    width: 60px;
}

.adjust__amount {
    width: 68px;
}

.adjust__add {
    padding: 0 12px;
}
</style>
