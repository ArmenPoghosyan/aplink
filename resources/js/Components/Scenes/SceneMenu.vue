<script setup>
// A scene's menu, for the home's owners: open its board to build it, move it
// to another room on the dashboard, or remove it. Put it inside the button
// that opens it.
import { computed } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import { link_to } from '@/composables/use_link';

const props = defineProps({
    scene: {
        type: Object,
        required: true,
    },
});

const $q = useQuasar();
const store = useStore();

const rooms = computed(() => store.getters['homes/rooms_of'](props.scene.home_uuid));

// The dialog's radio buttons can't hold null, so no room is ''
const move_to_room = () => {
    $q.dialog({
        title: `Move ${props.scene.name}`,
        message: 'The room it is shown in on the dashboard',
        options: {
            type: 'radio',
            model: props.scene.room_uuid ?? '',
            items: [
                ...rooms.value.map((room) => ({ label: room.name, value: room.uuid })),
                { label: 'Not in a room', value: '' },
            ],
        },
        cancel: { flat: true, noCaps: true, label: 'Cancel' },
        ok: { unelevated: true, noCaps: true, color: 'primary', label: 'Move' },
    }).onOk(async (room_uuid) => {
        if ((room_uuid || null) === props.scene.room_uuid) {
            return;
        }

        try {
            await store.dispatch('automations/update', { uuid: props.scene.uuid, changes: { room_uuid: room_uuid || null } });
        } catch {
            $q.notify({ type: 'negative', message: `Couldn't move ${props.scene.name}. Try again.` });
        }
    });
};

const remove = () => {
    $q.dialog({
        title: `Remove ${props.scene.name}?`,
        message: 'Its board is removed too, and the Scene blocks that set it set nothing.',
        cancel: { flat: true, noCaps: true, label: 'Cancel' },
        ok: { unelevated: true, noCaps: true, color: 'negative', label: 'Remove' },
    }).onOk(async () => {
        try {
            await store.dispatch('automations/remove', props.scene.uuid);
            $q.notify({ message: `${props.scene.name} removed.` });
        } catch {
            $q.notify({ type: 'negative', message: `Couldn't remove ${props.scene.name}. Try again.` });
        }
    });
};
</script>

<template>
    <q-menu anchor="bottom right" self="top right">
        <q-list>
            <q-item v-close-popup clickable v-bind="link_to(route('automations.edit', scene.uuid))">
                <q-item-section avatar><q-icon name="sym_r_account_tree" /></q-item-section>
                <q-item-section>Edit its board</q-item-section>
            </q-item>
            <q-item v-if="rooms.length" v-close-popup clickable @click="move_to_room">
                <q-item-section avatar><q-icon name="sym_r_meeting_room" /></q-item-section>
                <q-item-section>Move to a room</q-item-section>
            </q-item>
            <q-item v-close-popup clickable @click="remove">
                <q-item-section avatar><q-icon name="sym_r_delete" /></q-item-section>
                <q-item-section>Remove</q-item-section>
            </q-item>
        </q-list>
    </q-menu>
</template>
