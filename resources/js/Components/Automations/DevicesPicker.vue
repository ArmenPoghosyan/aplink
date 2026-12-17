<script setup>
// Picks some of the home's devices that can be commanded, not sensors: a list
// with a tick and the room of each. Says so when picked ones left the home.
import { computed, inject } from 'vue';
import { useStore } from 'vuex';

const props = defineProps({
    // The picked devices' uuids
    modelValue: {
        type: Array,
        required: true,
    },
    // Which devices it offers, of those that can be commanded
    allows: {
        type: Function,
        default: () => true,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue']);

const store = useStore();
// The automation's home, whose devices it can pick
const home_uuid = inject('home_uuid');

const options = computed(() =>
    store.getters['devices/in_home'](home_uuid.value)
        .filter((device) => !device.is_passive && props.allows(device))
        .map((device) => ({
            value: device.uuid,
            label: device.name,
            room: store.getters['homes/find_room'](device.room_uuid)?.name ?? 'Not in a room',
        })),
);

const devices = computed(() => props.modelValue.map((uuid) => store.getters['devices/find'](uuid)).filter(Boolean));
const missing = computed(() => props.modelValue.length - devices.value.length);
</script>

<template>
    <div class="devices-picker">
        <q-select
            class="nodrag"
            :model-value="modelValue"
            :options="options"
            :display-value="devices.map((device) => device.name).join(', ')"
            :disable="disabled"
            label="Devices"
            multiple
            outlined
            dense
            rounded
            emit-value
            map-options
            options-dense
            @update:model-value="emit('update:modelValue', $event)"
        >
            <template #option="{ itemProps, opt, selected }">
                <q-item v-bind="itemProps">
                    <q-item-section side>
                        <q-checkbox dense :model-value="selected" tabindex="-1" />
                    </q-item-section>
                    <q-item-section>
                        <q-item-label>{{ opt.label }}</q-item-label>
                        <q-item-label caption>{{ opt.room }}</q-item-label>
                    </q-item-section>
                </q-item>
            </template>
        </q-select>

        <div v-if="missing" class="text-body2 text-muted">
            {{ missing === 1 ? 'A device' : `${missing} devices` }} left the home.
        </div>
    </div>
</template>

<style scoped>
.devices-picker {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
</style>
