<script setup>
// A group's menu, for those who arrange the home: change its name and what's
// in it (`edit`, the page opens the dialog), move it to another room with what's
// in it, or delete it. Put it inside the button that opens it.
import { computed } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';

const props = defineProps({
    group: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['edit']);

const $q = useQuasar();
const store = useStore();

const rooms = computed(() => store.getters['homes/rooms_of'](props.group.home_uuid));

// The dialog's radio buttons can't hold null, so no room is ''
const move_to_room = () => {
    $q.dialog({
        title: `Move ${props.group.name}`,
        message: 'The room it is shown in, with what is in it',
        options: {
            type: 'radio',
            model: props.group.room_uuid ?? '',
            items: [
                ...rooms.value.map((room) => ({ label: room.name, value: room.uuid })),
                { label: 'Not in a room', value: '' },
            ],
        },
        cancel: { flat: true, noCaps: true, label: 'Cancel' },
        ok: { unelevated: true, noCaps: true, color: 'primary', label: 'Move' },
    }).onOk(async (room_uuid) => {
        if ((room_uuid || null) === props.group.room_uuid) {
            return;
        }

        try {
            await store.dispatch('groups/update', { uuid: props.group.uuid, changes: { room_uuid: room_uuid || null } });
        } catch {
            $q.notify({ type: 'negative', message: `Couldn't move ${props.group.name}. Try again.` });
        }
    });
};

const remove = () => {
    $q.dialog({
        title: `Delete ${props.group.name}?`,
        message: 'Its devices and scenes stay in the room, among the others.',
        cancel: { flat: true, noCaps: true, label: 'Cancel' },
        ok: { unelevated: true, noCaps: true, color: 'negative', label: 'Delete' },
    }).onOk(async () => {
        try {
            await store.dispatch('groups/remove', props.group);
            $q.notify({ message: `${props.group.name} deleted.` });
        } catch {
            $q.notify({ type: 'negative', message: `Couldn't delete ${props.group.name}. Try again.` });
        }
    });
};
</script>

<template>
    <q-menu anchor="bottom right" self="top right">
        <q-list>
            <q-item v-close-popup clickable @click="emit('edit')">
                <q-item-section avatar><q-icon name="sym_r_edit" /></q-item-section>
                <q-item-section>Edit group</q-item-section>
            </q-item>
            <q-item v-if="rooms.length" v-close-popup clickable @click="move_to_room">
                <q-item-section avatar><q-icon name="sym_r_meeting_room" /></q-item-section>
                <q-item-section>Move to a room</q-item-section>
            </q-item>
            <q-item v-close-popup clickable @click="remove">
                <q-item-section avatar><q-icon name="sym_r_delete" /></q-item-section>
                <q-item-section>Delete group</q-item-section>
            </q-item>
        </q-list>
    </q-menu>
</template>
