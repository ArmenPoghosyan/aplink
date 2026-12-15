<script setup>
// Creates or edits a room together with the devices in it. Ticking a device
// that is in another room moves it here.
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useQuasar } from 'quasar';
import { tone_of } from '@/composables/use_devices';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    home_id: {
        type: Number,
        required: true,
    },
    // null when creating a room
    room: {
        type: Object,
        default: null,
    },
    rooms: {
        type: Array,
        default: () => [],
    },
    devices: {
        type: Array,
        default: () => [],
    },
    device_types: {
        type: Object,
        default: () => ({}),
    },
});

const emit = defineEmits(['update:modelValue']);

const $q = useQuasar();

const room_suggestions = ['Living Room', 'Bedroom', 'Kitchen', 'Bathroom', 'Office', 'Hallway', 'Kids Room', 'Garage'];

const form = useForm({
    name: '',
    devices: [],
});

const suggestions = computed(() => {
    const taken = props.rooms.map((room) => room.name.toLowerCase());

    return room_suggestions.filter((name) => !taken.includes(name.toLowerCase()));
});

watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.name = props.room?.name ?? '';
        form.devices = props.room ? props.devices.filter((device) => device.room_id === props.room.id).map((device) => device.uuid) : [];
        form.clearErrors();
    },
);

const device_caption = (device) => {
    if (device.room_id === null) {
        return 'Not in a room';
    }

    if (device.room_id === props.room?.id) {
        return '';
    }

    const room_name = props.rooms.find((room) => room.id === device.room_id)?.name;

    return form.devices.includes(device.uuid) ? `Moves here from ${room_name}` : `In ${room_name}`;
};

const close = () => emit('update:modelValue', false);

const save = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            close();
            $q.notify({ type: 'positive', message: props.room ? 'Room saved.' : `${form.name} added.` });
        },
    };

    if (props.room) {
        form.patch(route('homes.rooms.update', [props.home_id, props.room.id]), options);
    } else {
        form.post(route('homes.rooms.store', props.home_id), options);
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
                        :loading="form.processing"
                    />
                </div>

                <div class="q-px-lg q-pt-md">
                    <q-input
                        v-model="form.name"
                        outlined
                        autofocus
                        label="Room name"
                        :error="!!form.errors.name"
                        :error-message="form.errors.name"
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
                                <span class="room-dialog__icon" :class="`tone-${tone_of(device, device_types[device.type])}`">
                                    <q-icon :name="device_types[device.type]?.icon ?? 'sym_r_devices'" size="20px" />
                                </span>
                            </q-item-section>
                            <q-item-section>
                                <q-item-label class="text-weight-bold">{{ device.name }}</q-item-label>
                                <q-item-label v-if="device_caption(device)" caption>
                                    {{ device_caption(device) }}
                                </q-item-label>
                            </q-item-section>
                            <q-item-section side>
                                <q-checkbox v-model="form.devices" :val="device.uuid" color="primary" />
                            </q-item-section>
                        </q-item>
                    </q-list>

                    <div v-if="form.errors.devices" class="text-negative text-caption q-px-sm">{{ form.errors.devices }}</div>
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
