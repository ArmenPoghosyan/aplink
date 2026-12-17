<script setup>
// Creates or edits a room together with the devices and scenes in it. Ticking
// one that is in another room moves it here.
import { computed, ref, watch } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import { tone_of } from '@/composables/use_devices';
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
    // null when creating a room
    room: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['update:modelValue']);

const $q = useQuasar();
const store = useStore();

const rooms = computed(() => store.getters['homes/rooms_of'](props.home_uuid));
const devices = computed(() => store.getters['devices/in_home'](props.home_uuid));
const scenes = computed(() => store.getters['automations/scenes_in_home'](props.home_uuid));
const type_of = (device) => store.getters['catalog/type_of'](device);

const room_suggestions = ['Living Room', 'Bedroom', 'Kitchen', 'Bathroom', 'Office', 'Hallway', 'Kids Room', 'Garage'];

const form = ref({
    name: '',
    devices: [],
    scenes: [],
});

// What the server refused, by field
const errors = ref({});
const saving = ref(false);

const suggestions = computed(() => {
    const taken = rooms.value.map((room) => room.name.toLowerCase());

    return room_suggestions.filter((name) => !taken.includes(name.toLowerCase()));
});

watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        const in_room = (list) => (props.room ? list.filter((item) => item.room_uuid === props.room.uuid).map((item) => item.uuid) : []);

        form.value = {
            name: props.room?.name ?? '',
            devices: in_room(devices.value),
            scenes: in_room(scenes.value),
        };
        errors.value = {};
    },
);

// Where a device or a scene is now, and whether it moves here: `ticked` is the
// list of the form it's ticked in
const place_caption = (item, ticked) => {
    if (item.room_uuid === null) {
        return 'Not in a room';
    }

    if (item.room_uuid === props.room?.uuid) {
        return '';
    }

    const room_name = rooms.value.find((room) => room.uuid === item.room_uuid)?.name;

    return ticked.includes(item.uuid) ? `Moves here from ${room_name}` : `In ${room_name}`;
};

const close = () => emit('update:modelValue', false);

const save = async () => {
    saving.value = true;

    try {
        const room = await store.dispatch('homes/save_room', {
            home_uuid: props.home_uuid,
            room_uuid: props.room?.uuid,
            ...form.value,
        });

        close();
        $q.notify({ type: 'positive', message: props.room ? 'Room saved.' : `${room.name} added.` });
    } catch (error) {
        errors.value = form_errors(error);
    } finally {
        saving.value = false;
    }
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
        <q-card class="room-dialog column no-wrap">
            <q-form class="col column no-wrap" @submit="save">
                <div class="row items-center no-wrap q-px-md q-pt-md q-pb-sm">
                    <q-btn flat round icon="sym_r_close" aria-label="Close" @click="close" />
                    <div class="col md-title q-px-sm ellipsis">{{ room ? 'Edit room' : 'Add a room' }}</div>
                    <q-btn
                        type="submit"
                        color="primary"
                        unelevated
                        no-caps
                        :label="room ? 'Save' : 'Add'"
                        :loading="saving"
                    />
                </div>

                <div class="q-px-lg q-pt-md">
                    <q-input
                        v-model="form.name"
                        outlined
                        autofocus
                        label="Room name"
                        :error="!!errors.name"
                        :error-message="errors.name"
                    >
                        <template #prepend><q-icon name="sym_r_meeting_room" /></template>
                    </q-input>

                    <div v-if="!room && suggestions.length" class="row" style="gap: 8px">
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
                    <div class="md-title-small text-muted q-px-sm q-mb-sm">Devices in this room</div>

                    <div v-if="!devices.length" class="text-body2 text-muted q-px-sm">
                        There are no devices in this home yet.
                    </div>

                    <q-list v-else>
                        <q-item v-for="device in devices" :key="device.uuid" v-ripple tag="label" class="room-dialog__device">
                            <q-item-section avatar>
                                <span class="room-dialog__icon" :class="`tone-${tone_of(device, type_of(device))}`">
                                    <q-icon :name="type_of(device).icon" size="20px" />
                                </span>
                            </q-item-section>
                            <q-item-section>
                                <q-item-label class="text-weight-bold">{{ device.name }}</q-item-label>
                                <q-item-label v-if="place_caption(device, form.devices)" caption>
                                    {{ place_caption(device, form.devices) }}
                                </q-item-label>
                            </q-item-section>
                            <q-item-section side>
                                <q-checkbox v-model="form.devices" :val="device.uuid" color="primary" />
                            </q-item-section>
                        </q-item>
                    </q-list>

                    <div v-if="errors.devices" class="text-negative text-caption q-px-sm">{{ errors.devices }}</div>

                    <template v-if="scenes.length">
                        <div class="md-title-small text-muted q-px-sm q-mt-lg q-mb-sm">Scenes in this room</div>

                        <q-list>
                            <q-item v-for="scene in scenes" :key="scene.uuid" v-ripple tag="label" class="room-dialog__device">
                                <q-item-section avatar>
                                    <span class="room-dialog__icon tone-amber">
                                        <q-icon name="sym_r_auto_awesome" size="20px" />
                                    </span>
                                </q-item-section>
                                <q-item-section>
                                    <q-item-label class="text-weight-bold">{{ scene.name }}</q-item-label>
                                    <q-item-label v-if="place_caption(scene, form.scenes)" caption>
                                        {{ place_caption(scene, form.scenes) }}
                                    </q-item-label>
                                </q-item-section>
                                <q-item-section side>
                                    <q-checkbox v-model="form.scenes" :val="scene.uuid" color="primary" />
                                </q-item-section>
                            </q-item>
                        </q-list>

                        <div v-if="errors.scenes" class="text-negative text-caption q-px-sm">{{ errors.scenes }}</div>
                    </template>
                </div>
            </q-form>
        </q-card>
    </q-dialog>
</template>

<style scoped>
.room-dialog {
    width: 100%;
    max-width: 500px;
    max-height: 90vh;
}

.q-dialog__inner--maximized .room-dialog {
    max-width: none;
    max-height: none;
}

.room-dialog__device {
    border-radius: 16px;
}

.room-dialog__icon {
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--tone-container);
    color: var(--tone-on-container);
}
</style>
