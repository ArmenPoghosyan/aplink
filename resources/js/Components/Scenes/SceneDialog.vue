<script setup>
// Creates or edits a scene: a name, and the states it sets on some of the
// home's devices. A device added comes with every state it has, as it is
// now, so a scene is quickly "the way things are"; then states are changed,
// removed or added back one by one.
import { computed, ref, watch } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import ValueInput from '@/Components/Automations/ValueInput.vue';
import { device_controls, tone_of } from '@/composables/use_devices';
import { starting_value } from '@/composables/use_automations';
import { form_errors } from '@/composables/use_errors';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    home_uuid: {
        type: String,
        required: true,
    },
    // null when creating a scene
    scene: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['update:modelValue']);

const $q = useQuasar();
const store = useStore();

const name_suggestions = ['Good morning', 'Good night', 'Movie night', 'Dinner', 'Away', 'Relax'];

const rooms = computed(() => store.getters['homes/rooms_of'](props.home_uuid));
const type_of = (device) => store.getters['catalog/type_of'](device);
const find_device = (uuid) => store.getters['devices/find'](uuid);

// The states a device can be set to: not its readings
const settable = (device) =>
    device_controls(device, store.state.catalog.abilities).filter((ability) => ability.control.type !== 'reading');

const room_name = (device) => rooms.value.find((room) => room.uuid === device.room_uuid)?.name ?? 'Not in a room';

const form = ref({
    name: '',
    // { <device uuid>: { <field>: value } }, in the order they were added
    states: {},
});

// What the server refused, by field
const errors = ref({});
const saving = ref(false);

watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.value = {
            name: props.scene?.name ?? '',
            // A copy to change: the store's own changes only when it's saved
            states: JSON.parse(JSON.stringify(props.scene?.states ?? {})),
        };
        errors.value = {};
    },
);

const suggestions = computed(() => {
    const taken = store.getters['scenes/in_home'](props.home_uuid).map((scene) => scene.name.toLowerCase());

    return name_suggestions.filter((name) => !taken.includes(name.toLowerCase()));
});

// The scene's devices that are still in the home, each with the states it
// sets and those it could add
const devices = computed(() =>
    Object.keys(form.value.states)
        .map(find_device)
        .filter((device) => device?.home_uuid === props.home_uuid)
        .map((device) => {
            const state = form.value.states[device.uuid];
            const abilities = settable(device);

            return {
                device,
                rows: abilities.filter((ability) => ability.field in state),
                addable: abilities.filter((ability) => !(ability.field in state)),
            };
        }),
);

// The home's devices that can be set and aren't in the scene yet
const addable_devices = computed(() =>
    store.getters['devices/in_home'](props.home_uuid).filter(
        (device) => !device.is_passive && !(device.uuid in form.value.states) && settable(device).length,
    ),
);

// Every state the device has, as it is now
const current_state = (device) =>
    Object.fromEntries(settable(device).map((ability) => [ability.field, starting_value(device, ability)]));

const add_device = (device) => {
    form.value.states[device.uuid] = current_state(device);
};

const remove_device = (device) => {
    delete form.value.states[device.uuid];
};

const fill_current = (device) => {
    form.value.states[device.uuid] = current_state(device);
};

const set_value = (device, ability, value) => {
    form.value.states[device.uuid][ability.field] = value;
};

const add_state = (device, ability) => set_value(device, ability, starting_value(device, ability));

const remove_state = (device, ability) => {
    delete form.value.states[device.uuid][ability.field];
};

// What a device's states were refused for, e.g. a value out of range
const states_error = computed(
    () => Object.entries(errors.value).find(([field]) => field === 'states' || field.startsWith('states.'))?.[1] ?? null,
);

const close = () => emit('update:modelValue', false);

const save = async () => {
    // A device left with no states sets nothing, so it isn't sent
    const states = Object.fromEntries(
        devices.value
            .filter(({ rows }) => rows.length)
            .map(({ device }) => [device.uuid, form.value.states[device.uuid]]),
    );
    const fields = { name: form.value.name.trim(), states };

    saving.value = true;

    try {
        if (props.scene) {
            await store.dispatch('scenes/update', { uuid: props.scene.uuid, changes: fields });
        } else {
            await store.dispatch('scenes/create', { home_uuid: props.home_uuid, ...fields });
        }

        close();
        $q.notify({ type: 'positive', message: props.scene ? 'Scene saved.' : `${fields.name} added.` });
    } catch (error) {
        errors.value = form_errors(error);
    } finally {
        saving.value = false;
    }
};

const remove = () => {
    const scene = props.scene;

    $q.dialog({
        title: `Remove ${scene.name}?`,
        message: 'Automations that set it will set nothing.',
        cancel: { flat: true, noCaps: true, label: 'Cancel' },
        ok: { unelevated: true, noCaps: true, color: 'negative', label: 'Remove' },
    }).onOk(async () => {
        try {
            await store.dispatch('scenes/remove', scene.uuid);
            close();
            $q.notify({ message: `${scene.name} removed.` });
        } catch {
            $q.notify({ type: 'negative', message: `Couldn't remove ${scene.name}. Try again.` });
        }
    });
};
</script>

<template>
    <q-dialog
        :model-value="modelValue"
        :maximized="$q.screen.lt.sm"
        transition-show="slide-up"
        transition-hide="slide-down"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <q-card class="scene-dialog column no-wrap">
            <q-form class="col column no-wrap" @submit="save">
                <div class="row items-center no-wrap q-px-md q-pt-md q-pb-sm">
                    <q-btn flat round icon="sym_r_close" aria-label="Close" @click="close" />
                    <div class="col md-title q-px-sm ellipsis">{{ scene ? 'Edit scene' : 'New scene' }}</div>
                    <q-btn
                        type="submit"
                        color="primary"
                        unelevated
                        no-caps
                        :label="scene ? 'Save' : 'Add'"
                        :loading="saving"
                        :disable="!devices.length"
                    />
                </div>

                <div class="q-px-lg q-pt-md">
                    <q-input
                        v-model="form.name"
                        outlined
                        :autofocus="!scene"
                        label="Scene name"
                        :error="!!errors.name"
                        :error-message="errors.name"
                    >
                        <template #prepend><q-icon name="sym_r_auto_awesome" /></template>
                    </q-input>

                    <div v-if="!scene && suggestions.length" class="row" style="gap: 8px">
                        <button
                            v-for="suggestion in suggestions"
                            :key="suggestion"
                            type="button"
                            class="md-chip"
                            @click="form.name = suggestion"
                        >
                            {{ suggestion }}
                        </button>
                    </div>
                </div>

                <div class="col scroll q-px-md q-pt-lg q-pb-md">
                    <div class="md-title-small text-muted q-px-sm q-mb-sm">What it sets</div>

                    <div v-if="!devices.length" class="scene-dialog__empty">
                        Add the devices it sets. Each comes as it is now, to change from there.
                    </div>

                    <div v-for="{ device, rows, addable } in devices" :key="device.uuid" class="scene-device">
                        <div class="scene-device__head">
                            <span class="scene-device__icon" :class="`tone-${tone_of(device, type_of(device))}`">
                                <q-icon :name="type_of(device).icon" size="20px" />
                            </span>
                            <div class="col" style="min-width: 0">
                                <div class="text-weight-medium ellipsis">{{ device.name }}</div>
                                <div class="text-caption text-muted ellipsis">{{ room_name(device) }}</div>
                            </div>
                            <q-btn
                                flat
                                round
                                dense
                                icon="sym_r_photo_camera"
                                :aria-label="`Set ${device.name} as it is now`"
                                @click="fill_current(device)"
                            >
                                <q-tooltip>As it is now</q-tooltip>
                            </q-btn>
                            <q-btn
                                flat
                                round
                                dense
                                icon="sym_r_delete"
                                :aria-label="`Leave ${device.name} out`"
                                @click="remove_device(device)"
                            />
                        </div>

                        <div v-for="ability in rows" :key="ability.field" class="scene-device__row">
                            <span class="scene-device__name">{{ ability.control.label }}</span>

                            <ValueInput
                                compact
                                :device="device"
                                :ability="ability"
                                :model-value="form.states[device.uuid][ability.field]"
                                @update:model-value="set_value(device, ability, $event)"
                            />

                            <q-btn
                                flat
                                round
                                dense
                                size="sm"
                                icon="sym_r_close"
                                :aria-label="`Don't set ${ability.control.label}`"
                                @click="remove_state(device, ability)"
                            />
                        </div>

                        <q-btn v-if="addable.length" flat rounded dense no-caps icon="sym_r_add" label="Add a state">
                            <q-menu anchor="bottom left" self="top left">
                                <q-list dense>
                                    <q-item
                                        v-for="ability in addable"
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

                    <div v-if="states_error" class="text-negative text-caption q-px-sm q-mb-sm">{{ states_error }}</div>

                    <q-btn
                        v-if="addable_devices.length"
                        unelevated
                        rounded
                        no-caps
                        class="btn-tonal"
                        icon="sym_r_add"
                        label="Add a device"
                    >
                        <q-menu anchor="bottom left" self="top left" max-height="320px">
                            <q-list>
                                <q-item
                                    v-for="device in addable_devices"
                                    :key="device.uuid"
                                    v-close-popup
                                    clickable
                                    @click="add_device(device)"
                                >
                                    <q-item-section avatar>
                                        <span class="scene-device__icon" :class="`tone-${tone_of(device, type_of(device))}`">
                                            <q-icon :name="type_of(device).icon" size="20px" />
                                        </span>
                                    </q-item-section>
                                    <q-item-section>
                                        <q-item-label>{{ device.name }}</q-item-label>
                                        <q-item-label caption>{{ room_name(device) }}</q-item-label>
                                    </q-item-section>
                                </q-item>
                            </q-list>
                        </q-menu>
                    </q-btn>
                </div>

                <div v-if="scene" class="q-px-md q-pb-md">
                    <q-btn flat rounded no-caps color="negative" icon="sym_r_delete" label="Remove scene" @click="remove" />
                </div>
            </q-form>
        </q-card>
    </q-dialog>
</template>

<style scoped>
.scene-dialog {
    width: 100%;
    max-width: 520px;
    max-height: 90vh;
}

.q-dialog__inner--maximized .scene-dialog {
    max-width: none;
    max-height: none;
}

.scene-dialog__empty {
    margin-bottom: 16px;
    padding: 24px;
    border: 1px dashed var(--md-outline-variant);
    border-radius: 20px;
    color: var(--md-on-surface-variant);
    text-align: center;
}

.scene-device {
    margin-bottom: 12px;
    padding: 12px 12px 8px 16px;
    border-radius: 20px;
    background: var(--md-surface-container);
}

.scene-device__head {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 4px;
}

.scene-device__icon {
    flex: none;
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--tone-container);
    color: var(--tone-on-container);
}

/* All the same height, whatever their value is picked with */
.scene-device__row {
    display: flex;
    align-items: center;
    gap: 8px;
    height: 48px;
    padding-left: 52px;
}

/* Pushes the value and the remove button to the row's end */
.scene-device__name {
    flex: 1;
    min-width: 0;
    font-size: 14px;
}

.scene-device > .q-btn {
    margin-left: 44px;
}
</style>
