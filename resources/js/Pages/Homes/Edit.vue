<script setup>
import { computed, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import RoomDialog from '@/Components/Devices/RoomDialog.vue';
import SectionCard from '@/Components/SectionCard.vue';
import { link_to } from '@/composables/use_link';
import { room_tone } from '@/composables/use_devices';
import { form_errors } from '@/composables/use_errors';

const props = defineProps({
    home_uuid: {
        type: String,
        required: true,
    },
});

const $q = useQuasar();
const store = useStore();

// The header switches from the home on show
watch(
    () => props.home_uuid,
    (uuid) => store.commit('homes/set_current', uuid),
    { immediate: true },
);

const home = computed(() => store.getters['homes/find'](props.home_uuid));
const rooms = computed(() => store.getters['homes/rooms_of'](props.home_uuid));
const devices = computed(() => store.getters['devices/in_home'](props.home_uuid));

const pluralize = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

// The home's name, as typed
const name = ref('');
const name_error = ref('');
const saving_name = ref(false);

watch(
    () => home.value?.name,
    (saved_name) => (name.value = saved_name ?? ''),
    { immediate: true },
);

const name_changed = computed(() => name.value.trim() !== home.value?.name);

const save_name = async () => {
    saving_name.value = true;

    try {
        await store.dispatch('homes/rename', { uuid: props.home_uuid, name: name.value });
        name_error.value = '';
        $q.notify({ type: 'positive', message: 'Home renamed.' });
    } catch (error) {
        name_error.value = form_errors(error).name ?? '';
    } finally {
        saving_name.value = false;
    }
};

// Time and place: the automations' times of day go by the time zone, their
// sunrise and sunset by the location
const device_timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const all_timezones = Intl.supportedValuesOf?.('timeZone') ?? [device_timezone, 'UTC'];
const timezone_options = ref(all_timezones);

const find_timezone = (typed, update) =>
    update(() => {
        const needle = typed.toLowerCase().replaceAll(' ', '_');
        timezone_options.value = all_timezones.filter((timezone) => timezone.toLowerCase().includes(needle));
    });

const save_place = async (changes, done_message) => {
    try {
        await store.dispatch('homes/update', { uuid: props.home_uuid, changes });
        $q.notify({ type: 'positive', message: done_message });

        return true;
    } catch (error) {
        const errors = form_errors(error);
        $q.notify({ type: 'negative', message: Object.values(errors)[0] ?? "Couldn't save it. Try again." });

        return false;
    }
};

const set_timezone = (timezone) => save_place({ timezone }, 'Time zone saved.');

// The location as typed
const latitude = ref('');
const longitude = ref('');
const locating = ref(false);

watch(
    () => [home.value?.latitude, home.value?.longitude],
    ([saved_latitude, saved_longitude]) => {
        latitude.value = saved_latitude ?? '';
        longitude.value = saved_longitude ?? '';
    },
    { immediate: true },
);

const place_changed = computed(
    () => String(latitude.value) !== String(home.value?.latitude ?? '') || String(longitude.value) !== String(home.value?.longitude ?? ''),
);

const save_location = () =>
    save_place(
        {
            latitude: latitude.value === '' ? null : Number(latitude.value),
            longitude: longitude.value === '' ? null : Number(longitude.value),
        },
        'Location saved.',
    );

// Where this device is, rounded to about 100 m: enough for the sun
const locate = () => {
    locating.value = true;

    navigator.geolocation.getCurrentPosition(
        ({ coords }) => {
            latitude.value = Number(coords.latitude.toFixed(3));
            longitude.value = Number(coords.longitude.toFixed(3));
            locating.value = false;
        },
        () => {
            locating.value = false;
            $q.notify({ type: 'negative', message: "Couldn't find where this device is. Type the location in instead." });
        },
        { timeout: 15000 },
    );
};

const devices_in = (room) => devices.value.filter((device) => device.room_uuid === room.uuid);
const devices_without_room = computed(() => devices.value.filter((device) => device.room_uuid === null));

// Up to three device icons previewed on each room card
const device_icons = (room) =>
    devices_in(room)
        .slice(0, 3)
        .map((device) => store.getters['catalog/type_of'](device).icon);

const room_dialog_open = ref(false);
const editing_room = ref(null);

const open_room = (room = null) => {
    editing_room.value = room;
    room_dialog_open.value = true;
};

const delete_room = (room) => {
    $q.dialog({
        title: `Delete ${room.name}?`,
        message: "Its devices stay in your home, they just won't be in a room.",
        cancel: { flat: true, noCaps: true, label: 'Cancel' },
        ok: { unelevated: true, noCaps: true, color: 'negative', label: 'Delete room' },
    }).onOk(async () => {
        try {
            await store.dispatch('homes/delete_room', room);
            $q.notify({ message: `${room.name} deleted.` });
        } catch {
            $q.notify({ type: 'negative', message: `Couldn't delete ${room.name}. Try again.` });
        }
    });
};
</script>

<template>
    <AuthenticatedLayout title="Home settings" :subtitle="home?.name">
        <Head title="Home settings" />

        <div class="max-width-lg column" style="gap: 24px">
            <SectionCard title="Home" description="The name everyone in this home sees." icon="sym_r_home" tone="cyan">
                <q-form v-if="home?.can_manage" class="row items-start" style="gap: 12px" @submit="save_name">
                    <q-input
                        v-model="name"
                        outlined
                        label="Home name"
                        class="col-12 col-sm"
                        :error="!!name_error"
                        :error-message="name_error"
                    />
                    <q-btn
                        type="submit"
                        color="primary"
                        unelevated
                        no-caps
                        label="Save"
                        class="col-12 col-sm-auto"
                        style="height: 56px"
                        :disable="!name_changed"
                        :loading="saving_name"
                    />
                </q-form>
                <div v-else class="text-body1">{{ home?.name }}</div>
            </SectionCard>

            <SectionCard
                title="Time and place"
                description="The automations go by the home's time of day, and by the sunrise and sunset where it is."
                icon="sym_r_schedule"
                tone="orange"
            >
                <div v-if="home?.can_manage" class="column" style="gap: 16px">
                    <div class="row items-start" style="gap: 12px">
                        <q-select
                            :model-value="home.timezone"
                            :options="timezone_options"
                            outlined
                            use-input
                            fill-input
                            hide-selected
                            input-debounce="0"
                            label="Time zone"
                            class="col-12 col-sm"
                            @filter="find_timezone"
                            @update:model-value="set_timezone"
                        />
                        <q-btn
                            v-if="home.timezone !== device_timezone"
                            flat
                            no-caps
                            color="primary"
                            :label="`Use ${device_timezone.replaceAll('_', ' ')}`"
                            class="col-12 col-sm-auto"
                            style="height: 56px"
                            @click="set_timezone(device_timezone)"
                        />
                    </div>

                    <q-form class="row items-start" style="gap: 12px" @submit="save_location">
                        <q-input v-model="latitude" outlined type="number" step="any" label="Latitude" class="col-12 col-sm" />
                        <q-input v-model="longitude" outlined type="number" step="any" label="Longitude" class="col-12 col-sm" />
                        <q-btn
                            flat
                            no-caps
                            color="primary"
                            icon="sym_r_my_location"
                            label="Where I am"
                            class="col-12 col-sm-auto"
                            style="height: 56px"
                            :loading="locating"
                            @click="locate"
                        />
                        <q-btn
                            type="submit"
                            color="primary"
                            unelevated
                            no-caps
                            label="Save"
                            class="col-12 col-sm-auto"
                            style="height: 56px"
                            :disable="!place_changed"
                        />
                    </q-form>
                </div>

                <div v-else class="text-body1">
                    {{ home?.timezone?.replaceAll('_', ' ') }}
                    <template v-if="home?.latitude !== null">· {{ home?.latitude }}, {{ home?.longitude }}</template>
                </div>
            </SectionCard>

            <SectionCard
                title="Rooms"
                description="Group devices by room. A device is in one room at a time."
                icon="sym_r_meeting_room"
                tone="violet"
            >
                <div class="room-grid">
                    <div
                        v-for="room in rooms"
                        :key="room.uuid"
                        class="room-card"
                        :class="`tone-${room_tone(room.uuid)}`"
                        :role="home?.can_manage ? 'button' : undefined"
                        :tabindex="home?.can_manage ? 0 : undefined"
                        @click="home?.can_manage && open_room(room)"
                        @keydown.enter.self="home?.can_manage && open_room(room)"
                    >
                        <div class="row items-start no-wrap">
                            <span class="room-card__icon"><q-icon name="sym_r_meeting_room" size="22px" /></span>
                            <q-space />
                            <q-btn
                                v-if="home?.can_manage"
                                flat
                                round
                                dense
                                icon="sym_r_more_vert"
                                :aria-label="`${room.name} options`"
                                @click.stop
                            >
                                <q-menu anchor="bottom right" self="top right">
                                    <q-list style="min-width: 180px" class="q-py-sm">
                                        <q-item v-close-popup clickable @click="open_room(room)">
                                            <q-item-section avatar><q-icon name="sym_r_edit" /></q-item-section>
                                            <q-item-section>Edit</q-item-section>
                                        </q-item>
                                        <q-item v-close-popup clickable class="text-negative" @click="delete_room(room)">
                                            <q-item-section avatar><q-icon name="sym_r_delete" /></q-item-section>
                                            <q-item-section>Delete</q-item-section>
                                        </q-item>
                                    </q-list>
                                </q-menu>
                            </q-btn>
                        </div>

                        <div class="room-card__name ellipsis">{{ room.name }}</div>
                        <div class="row items-center no-wrap" style="gap: 6px">
                            <span class="room-card__count">{{ pluralize(devices_in(room).length, 'device') }}</span>
                            <q-icon
                                v-for="(icon, index) in device_icons(room)"
                                :key="index"
                                :name="icon"
                                size="16px"
                                class="room-card__device-icon"
                            />
                        </div>
                    </div>

                    <button v-if="home?.can_manage" type="button" class="room-card room-card--add" @click="open_room()">
                        <span class="room-card__icon"><q-icon name="sym_r_add" size="24px" /></span>
                        <span class="room-card__name">Add a room</span>
                    </button>
                </div>

                <div v-if="!rooms.length && !home?.can_manage" class="text-body2 text-muted">No rooms yet.</div>

                <div v-if="rooms.length && devices_without_room.length" class="text-body2 text-muted q-mt-md">
                    {{ pluralize(devices_without_room.length, 'device') }} not in a room yet.
                </div>
            </SectionCard>

            <SectionCard
                title="Other homes"
                description="Keep the devices of another place apart, like a country house or an office."
                icon="sym_r_add_home"
                tone="rose"
            >
                <q-btn
                    unelevated
                    no-caps
                    class="btn-tonal"
                    icon="sym_r_add"
                    label="Create another home"
                    v-bind="link_to(route('homes.create'))"
                />
            </SectionCard>
        </div>

        <RoomDialog
            v-model="room_dialog_open"
            :home_uuid="home_uuid"
            :room="editing_room"
        />
    </AuthenticatedLayout>
</template>

<style scoped>
.room-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

@media (min-width: 600px) {
    .room-grid {
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    }
}

.room-card {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-height: 136px;
    padding: 14px 10px 16px 16px;
    border-radius: 24px;
    background: var(--tone-container);
    color: var(--tone-on-container);
    text-align: left;
    cursor: pointer;
    transition:
        box-shadow 0.2s ease,
        transform 0.15s cubic-bezier(0.2, 0, 0, 1);
}

.room-card:hover {
    box-shadow: 0 12px 28px -14px var(--tone-solid);
}

.room-card:active {
    transform: scale(0.98);
}

.room-card:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.room-card__icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    border-radius: 14px;
    background: var(--tone-solid);
    color: var(--tone-on-solid);
}

.room-card__name {
    margin-top: auto;
    font-size: 17px;
    font-weight: 700;
    line-height: 1.25;
}

.room-card__count {
    font-size: 13px;
    font-weight: 500;
    opacity: 0.8;
}

.room-card__device-icon {
    opacity: 0.7;
}

.room-card--add {
    justify-content: space-between;
    border: 2px dashed var(--md-outline-variant);
    background: transparent;
    color: var(--md-on-surface-variant);
    font: inherit;
}

.room-card--add .room-card__icon {
    background: var(--md-secondary-container);
    color: var(--md-on-secondary-container);
}

.room-card--add:hover {
    box-shadow: none;
    border-color: var(--md-primary);
    color: var(--md-primary);
}
</style>
