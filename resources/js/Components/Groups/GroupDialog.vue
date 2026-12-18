<script setup>
// Makes or edits a group on the dashboard: its name and which of its room's
// devices and scenes are in it. Ticking one that is in another group moves it
// here. A new group comes with the two tiles dropped into each other ticked.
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
    // The room its devices and scenes are in: null for none
    room_uuid: {
        type: String,
        default: null,
    },
    // null when making a group
    group: {
        type: Object,
        default: null,
    },
    // What a new group starts with, by uuid
    items: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['update:modelValue']);

const $q = useQuasar();
const store = useStore();

const room_uuids = computed(() => new Set(store.getters['homes/rooms_of'](props.home_uuid).map((room) => room.uuid)));

// In the room, or in none when that's what the room is. A room deleted on
// another page counts as none.
const in_room = (item) =>
    props.room_uuid ? item.room_uuid === props.room_uuid : !room_uuids.value.has(item.room_uuid);

const devices = computed(() => store.getters['devices/in_home'](props.home_uuid).filter(in_room));
const scenes = computed(() => store.getters['automations/scenes_in_home'](props.home_uuid).filter(in_room));
const type_of = (device) => store.getters['catalog/type_of'](device);

const form = ref({
    name: '',
    items: [],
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
            name: props.group?.name ?? '',
            items: props.group ? store.getters['groups/items_of'](props.group.uuid).map((item) => item.uuid) : [...props.items],
        };
        errors.value = {};
    },
);

// Whether it's in another group now, and whether it moves here
const group_caption = (item) => {
    const other = item.group_uuid && item.group_uuid !== props.group?.uuid ? store.getters['groups/find'](item.group_uuid) : null;

    if (!other) {
        return '';
    }

    return form.value.items.includes(item.uuid) ? `Moves here from ${other.name}` : `In ${other.name}`;
};

const close = () => emit('update:modelValue', false);

const save = async () => {
    saving.value = true;

    try {
        if (props.group) {
            await store.dispatch('groups/update', { uuid: props.group.uuid, changes: form.value });
        } else {
            await store.dispatch('groups/create', { home_uuid: props.home_uuid, room_uuid: props.room_uuid, ...form.value });
        }

        close();
        $q.notify({ type: 'positive', message: props.group ? 'Group saved.' : `${form.value.name} made.` });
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
        <q-card class="group-dialog column no-wrap">
            <q-form class="col column no-wrap" @submit="save">
                <div class="row items-center no-wrap q-px-md q-pt-md q-pb-sm">
                    <q-btn flat round icon="sym_r_close" aria-label="Close" @click="close" />
                    <div class="col md-title q-px-sm ellipsis">{{ group ? 'Edit group' : 'New group' }}</div>
                    <q-btn
                        type="submit"
                        color="primary"
                        unelevated
                        no-caps
                        :label="group ? 'Save' : 'Make'"
                        :loading="saving"
                        :disable="!form.items.length"
                    />
                </div>

                <div class="q-px-lg q-pt-md">
                    <q-input
                        v-model="form.name"
                        outlined
                        autofocus
                        label="Group name"
                        placeholder="e.g. Ceiling lights"
                        :error="!!errors.name"
                        :error-message="errors.name"
                    >
                        <template #prepend><q-icon name="sym_r_folder" /></template>
                    </q-input>
                </div>

                <div class="col scroll q-px-md q-pb-md">
                    <div class="md-title-small text-muted q-px-sm q-mb-sm">In this group</div>

                    <q-list>
                        <q-item v-for="device in devices" :key="device.uuid" v-ripple tag="label" class="group-dialog__item">
                            <q-item-section avatar>
                                <span class="group-dialog__icon" :class="`tone-${tone_of(device, type_of(device))}`">
                                    <q-icon :name="type_of(device).icon" size="20px" />
                                </span>
                            </q-item-section>
                            <q-item-section>
                                <q-item-label class="text-weight-bold">{{ device.name }}</q-item-label>
                                <q-item-label v-if="group_caption(device)" caption>{{ group_caption(device) }}</q-item-label>
                            </q-item-section>
                            <q-item-section side>
                                <q-checkbox v-model="form.items" :val="device.uuid" color="primary" />
                            </q-item-section>
                        </q-item>

                        <q-item v-for="scene in scenes" :key="scene.uuid" v-ripple tag="label" class="group-dialog__item">
                            <q-item-section avatar>
                                <span class="group-dialog__icon tone-amber">
                                    <q-icon name="sym_r_auto_awesome" size="20px" />
                                </span>
                            </q-item-section>
                            <q-item-section>
                                <q-item-label class="text-weight-bold">{{ scene.name }}</q-item-label>
                                <q-item-label v-if="group_caption(scene)" caption>{{ group_caption(scene) }}</q-item-label>
                            </q-item-section>
                            <q-item-section side>
                                <q-checkbox v-model="form.items" :val="scene.uuid" color="primary" />
                            </q-item-section>
                        </q-item>
                    </q-list>

                    <div v-if="errors.items" class="text-negative text-caption q-px-sm">{{ errors.items }}</div>
                </div>
            </q-form>
        </q-card>
    </q-dialog>
</template>

<style scoped>
.group-dialog {
    width: 100%;
    max-width: 500px;
    max-height: 90vh;
}

.q-dialog__inner--maximized .group-dialog {
    max-width: none;
    max-height: none;
}

.group-dialog__item {
    border-radius: 16px;
}

.group-dialog__icon {
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--tone-container);
    color: var(--tone-on-container);
}
</style>
