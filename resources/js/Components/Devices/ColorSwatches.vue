<script setup>
// Preset light colours plus a custom picker. Values are 0xRRGGBB integers.
import { computed, ref, watch } from 'vue';
import { hex_to_int, int_to_hex } from '@/composables/use_devices';

const props = defineProps({
    value: {
        type: Number,
        default: null,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['change']);

const presets = [
    { label: 'Warm white', value: 0xffc58f },
    { label: 'White', value: 0xffffff },
    { label: 'Red', value: 0xff0000 },
    { label: 'Orange', value: 0xff7a00 },
    { label: 'Yellow', value: 0xffd400 },
    { label: 'Green', value: 0x00e05a },
    { label: 'Cyan', value: 0x00d5ff },
    { label: 'Blue', value: 0x2050ff },
    { label: 'Purple', value: 0x9b30ff },
    { label: 'Pink', value: 0xff2d95 },
];

const custom_hex = ref(int_to_hex(props.value));

watch(
    () => props.value,
    (value) => (custom_hex.value = int_to_hex(value)),
);

const is_custom = computed(() => props.value !== null && !presets.some((preset) => preset.value === props.value));

// Dark check marks on light swatches, white ones on dark swatches
const check_color = (value) => {
    const luminance = (0.299 * ((value >> 16) & 0xff) + 0.587 * ((value >> 8) & 0xff) + 0.114 * (value & 0xff)) / 255;

    return luminance > 0.6 ? '#1b1b1b' : '#ffffff';
};
</script>

<template>
    <div class="color-swatches">
        <button
            v-for="preset in presets"
            :key="preset.value"
            type="button"
            class="color-swatches__swatch"
            :class="{ 'color-swatches__swatch--selected': preset.value === value }"
            :style="{ background: int_to_hex(preset.value), color: check_color(preset.value) }"
            :disabled="disabled"
            :aria-label="preset.label"
            :aria-pressed="preset.value === value"
            @click="emit('change', preset.value)"
        >
            <q-icon v-if="preset.value === value" name="sym_r_check" size="22px" />
            <q-tooltip>{{ preset.label }}</q-tooltip>
        </button>

        <button
            type="button"
            class="color-swatches__swatch color-swatches__swatch--custom"
            :class="{ 'color-swatches__swatch--selected': is_custom }"
            :style="is_custom ? { background: int_to_hex(value), color: check_color(value) } : null"
            :disabled="disabled"
            aria-label="Custom colour"
        >
            <q-icon :name="is_custom ? 'sym_r_check' : 'sym_r_add'" size="22px" :color="is_custom ? undefined : 'white'" />
            <q-popup-proxy v-if="!disabled" :breakpoint="600">
                <q-color
                    v-model="custom_hex"
                    format-model="hex"
                    no-header-tabs
                    default-view="spectrum"
                    @change="(hex) => emit('change', hex_to_int(hex))"
                />
            </q-popup-proxy>
        </button>
    </div>
</template>

<style scoped>
.color-swatches {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    justify-content: center;
}

.color-swatches__swatch {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    border: 1px solid color-mix(in srgb, var(--md-on-surface) 14%, transparent);
    display: grid;
    place-items: center;
    cursor: pointer;
    padding: 0;
    transition: transform 0.15s cubic-bezier(0.2, 0, 0, 1);
}

.color-swatches__swatch:hover:not(:disabled) {
    transform: scale(1.1);
}

.color-swatches__swatch:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 3px;
}

.color-swatches__swatch:disabled {
    cursor: not-allowed;
    opacity: 0.4;
}

.color-swatches__swatch--selected {
    box-shadow:
        0 0 0 3px var(--md-surface-container-low),
        0 0 0 5px var(--md-on-surface);
}

.color-swatches__swatch--custom {
    background: conic-gradient(#ff0000, #ffd400, #00e05a, #00d5ff, #2050ff, #9b30ff, #ff0000);
}
</style>
