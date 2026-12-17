<script setup>
// A Scene block on an automation's or a scene's board: each time a block fires
// into it, or an output wired into it turns on, it sets one of the home's other
// scenes, running its board as the devices are then, and fires on. Scenes are
// made on the Automations page.
import { computed, inject } from 'vue';
import { Handle, Position, useVueFlow } from '@vue-flow/core';
import { useStore } from 'vuex';
import BlockCard from '@/Components/Automations/BlockCard.vue';
import BlockOutput from '@/Components/Automations/BlockOutput.vue';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    // { scene: uuid }
    data: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const store = useStore();
const editable = inject('editable');
const home_uuid = inject('home_uuid');
const board_uuid = inject('automation_uuid');
const { updateNodeData } = useVueFlow();

// A scene doesn't set itself
const scenes = computed(() =>
    store.getters['automations/scenes_in_home'](home_uuid.value).filter((scene) => scene.uuid !== board_uuid.value),
);
const options = computed(() => scenes.value.map((scene) => ({ value: scene.uuid, label: scene.name })));
const scene = computed(() => scenes.value.find((scene) => scene.uuid === props.data.scene) ?? null);

// The devices its Set State and Adjust blocks set, e.g. "Lamp, Fan"
const devices_text = computed(() =>
    [...new Set((scene.value?.blocks ?? []).flatMap((block) => block.data.devices ?? []))]
        .map((uuid) => store.getters['devices/find'](uuid)?.name)
        .filter(Boolean)
        .join(', '),
);

const note = computed(() => {
    if (!scenes.value.length) {
        return 'No scenes to set yet. Make one on the Automations page.';
    }

    if (props.data.scene && !scene.value) {
        return 'Its scene was removed. Pick another.';
    }

    return scene.value ? `Sets ${devices_text.value || 'nothing'}` : null;
});
</script>

<template>
    <BlockCard :id="id" title="Scene" :subtitle="scene?.name ?? 'Pick a scene'" icon="sym_r_auto_awesome" tone="amber" :selected="selected">
        <Handle id="in" type="target" :position="Position.Left" />

        <div class="scene-block">
            <q-select
                class="nodrag"
                :model-value="scene ? data.scene : null"
                :options="options"
                :disable="!editable || !options.length"
                label="Scene"
                outlined
                dense
                rounded
                emit-value
                map-options
                options-dense
                @update:model-value="updateNodeData(props.id, { scene: $event })"
            />
            <div v-if="note" class="scene-block__note" :class="{ 'text-negative': data.scene && !scene }">{{ note }}</div>
        </div>

        <BlockOutput handle="out" name="Then" when="once set" />
    </BlockCard>
</template>

<style scoped>
.scene-block {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 4px 16px 8px;
}

.scene-block__note {
    font-size: 12px;
    color: var(--md-on-surface-variant);
}
</style>
