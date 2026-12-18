<script setup>
// "Turn on all" and "Turn off all" for a room's or a group's devices, each
// shown only when it would change something
import { computed } from 'vue';
import { useStore } from 'vuex';
import { can_control, find_control, is_on } from '@/composables/use_devices';

const props = defineProps({
    devices: {
        type: Array,
        required: true,
    },
});

const store = useStore();

const abilities = computed(() => store.state.catalog.abilities);

// Those that can be switched on and off right now
const switchable = computed(() =>
    props.devices.filter((device) => can_control(device) && find_control(device, abilities.value, 'toggle')),
);

const can_switch_all = (on) =>
    switchable.value.length > 1 && switchable.value.some((device) => is_on(device, abilities.value) !== on);

// Each board gets one message for all of its devices, so they switch together
const switch_all = (on) =>
    store.dispatch(
        'devices/set_states',
        Object.fromEntries(
            switchable.value
                .filter((device) => is_on(device, abilities.value) !== on)
                .map((device) => [device.uuid, { [find_control(device, abilities.value, 'toggle').field]: on }]),
        ),
    );
</script>

<template>
    <div class="row no-wrap" style="gap: 4px">
        <q-btn
            v-if="can_switch_all(true)"
            flat
            rounded
            no-caps
            dense
            padding="4px 12px"
            icon="sym_r_toggle_on"
            label="Turn on all"
            @click="switch_all(true)"
        />
        <q-btn
            v-if="can_switch_all(false)"
            flat
            rounded
            no-caps
            dense
            padding="4px 12px"
            icon="sym_r_toggle_off"
            label="Turn off all"
            @click="switch_all(false)"
        />
    </div>
</template>
