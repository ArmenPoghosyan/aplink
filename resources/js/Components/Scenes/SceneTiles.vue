<script setup>
// The home's scenes, on the dashboard above its rooms: a tap sets one. The
// home's owners also make new ones and edit them. With no scenes, owners see
// one tile to make the first, and the others see nothing.
import { computed, ref } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import SceneDialog from '@/Components/Scenes/SceneDialog.vue';

const props = defineProps({
    home_uuid: {
        type: String,
        required: true,
    },
});

const $q = useQuasar();
const store = useStore();

const can_manage = computed(() => Boolean(store.getters['homes/find'](props.home_uuid)?.can_manage));
const scenes = computed(() => store.getters['scenes/in_home'](props.home_uuid));

// The scene's devices still in the home
const devices_of = (scene) =>
    Object.keys(scene.states)
        .map((uuid) => store.getters['devices/find'](uuid))
        .filter((device) => device?.home_uuid === props.home_uuid);

const names = (devices) => devices.map((device) => device.name).join(', ');

// e.g. "3 devices · 1 offline"
const caption = (scene) => {
    const devices = devices_of(scene);
    const offline = devices.filter((device) => !device.is_online).length;

    return [`${devices.length} device${devices.length === 1 ? '' : 's'}`, offline ? `${offline} offline` : null]
        .filter(Boolean)
        .join(' · ');
};

// The scene being set right now, for its tile's spinner
const activating = ref(null);

const activate = async (scene) => {
    const devices = devices_of(scene);
    const offline = devices.filter((device) => !device.is_online);

    if (devices.length && offline.length === devices.length) {
        $q.notify({ type: 'negative', message: `${names(offline)} ${offline.length === 1 ? 'is' : 'are'} offline.` });
        return;
    }

    activating.value = scene.uuid;

    try {
        // Not sent, it couldn't reach them and has said so
        if (!(await store.dispatch('devices/activate_scene', scene))) {
            return;
        }

        $q.notify({
            icon: 'sym_r_auto_awesome',
            message: `${scene.name} is set.`,
            caption: offline.length ? `${names(offline)} ${offline.length === 1 ? 'was' : 'were'} offline.` : undefined,
        });
    } finally {
        activating.value = null;
    }
};

const dialog_open = ref(false);
const edited = ref(null);

const open_dialog = (scene) => {
    edited.value = scene;
    dialog_open.value = true;
};
</script>

<template>
    <section v-if="scenes.length || can_manage" class="scenes">
        <header class="scenes__header">
            <h2 class="scenes__title">Scenes</h2>
            <q-btn
                v-if="can_manage && scenes.length"
                flat
                rounded
                no-caps
                dense
                padding="4px 12px"
                icon="sym_r_add"
                label="New scene"
                @click="open_dialog(null)"
            />
        </header>

        <div class="scenes__grid">
            <div v-for="scene in scenes" :key="scene.uuid" class="scene-tile">
                <button
                    type="button"
                    class="scene-tile__main"
                    :disabled="activating === scene.uuid"
                    :aria-label="`Set ${scene.name}`"
                    @click="activate(scene)"
                >
                    <span class="scene-tile__icon tone-amber">
                        <q-spinner v-if="activating === scene.uuid" size="20px" />
                        <q-icon v-else name="sym_r_auto_awesome" size="22px" />
                    </span>
                    <span class="scene-tile__text">
                        <span class="scene-tile__name ellipsis">{{ scene.name }}</span>
                        <span class="scene-tile__caption ellipsis">{{ caption(scene) }}</span>
                    </span>
                </button>

                <q-btn
                    v-if="can_manage"
                    flat
                    round
                    dense
                    class="scene-tile__edit"
                    icon="sym_r_edit"
                    :aria-label="`Edit ${scene.name}`"
                    @click="open_dialog(scene)"
                />
            </div>

            <button v-if="can_manage && !scenes.length" type="button" class="scene-tile scene-tile--new" @click="open_dialog(null)">
                <span class="scene-tile__icon">
                    <q-icon name="sym_r_add" size="22px" />
                </span>
                <span class="scene-tile__text">
                    <span class="scene-tile__name">New scene</span>
                    <span class="scene-tile__caption">Set several devices with one tap</span>
                </span>
            </button>
        </div>

        <SceneDialog v-model="dialog_open" :home_uuid="home_uuid" :scene="edited" />
    </section>
</template>

<style scoped>
.scenes__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 36px;
    margin-bottom: 16px;
}

.scenes__title {
    margin: 0;
    font-size: 16px;
    font-weight: 500;
    line-height: 1.4;
}

.scenes__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

@media (min-width: 600px) {
    .scenes__grid {
        grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    }
}

.scene-tile {
    position: relative;
    display: flex;
    align-items: center;
    min-width: 0;
    border-radius: 24px;
    background: var(--md-tile);
    box-shadow: var(--md-tile-shadow);
}

.scene-tile__main,
.scene-tile--new {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 16px 12px 12px;
    border: 0;
    border-radius: inherit;
    background: none;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.scene-tile:has(.scene-tile__edit) .scene-tile__main {
    padding-right: 48px;
}

.scene-tile__main:hover,
.scene-tile--new:hover {
    background: color-mix(in srgb, var(--md-on-surface) 4%, transparent);
}

.scene-tile__main:focus-visible,
.scene-tile--new:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.scene-tile__main:disabled {
    cursor: progress;
}

.scene-tile--new {
    border: 1px dashed var(--md-outline-variant);
    background: none;
    box-shadow: none;
}

.scene-tile__icon {
    flex: none;
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: var(--tone-container, var(--md-secondary-container));
    color: var(--tone-on-container, var(--md-on-secondary-container));
}

.scene-tile__text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.scene-tile__name {
    font-size: 15px;
    font-weight: 500;
}

.scene-tile__caption {
    margin-top: 2px;
    font-size: 13px;
    color: var(--md-on-surface-variant);
}

.scene-tile__edit {
    position: absolute;
    right: 8px;
    color: var(--md-on-surface-variant);
}
</style>
