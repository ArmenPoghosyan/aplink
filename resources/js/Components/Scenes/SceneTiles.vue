<script setup>
// The home's scenes, on the dashboard above its rooms: a tap sets one, running
// its board as the devices are now. The home's owners also make new ones and
// open their boards to build them. With no scenes, owners see one tile to make
// the first, and the others see nothing.
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import { link_to } from '@/composables/use_link';

const props = defineProps({
    home_uuid: {
        type: String,
        required: true,
    },
});

const $q = useQuasar();
const store = useStore();

const can_manage = computed(() => Boolean(store.getters['homes/find'](props.home_uuid)?.can_manage));
const scenes = computed(() => store.getters['automations/scenes_in_home'](props.home_uuid));

// The devices its Set State and Adjust blocks set, that are still in the home
const devices_of = (scene) => {
    const uuids = new Set(scene.blocks.flatMap((block) => block.data.devices ?? []));

    return [...uuids].map((uuid) => store.getters['devices/find'](uuid)).filter((device) => device?.home_uuid === props.home_uuid);
};

// e.g. "3 devices · 1 offline"
const caption = (scene) => {
    const devices = devices_of(scene);
    const offline = devices.filter((device) => !device.is_online).length;

    return [`${devices.length} device${devices.length === 1 ? '' : 's'}`, offline ? `${offline} offline` : null]
        .filter(Boolean)
        .join(' · ');
};

// The scene being set right now, for its tile's spinner. The devices change
// on screen as the server tells every open page.
const setting = ref(null);

const set_scene = async (scene) => {
    setting.value = scene.uuid;

    try {
        await store.dispatch('automations/run', scene.uuid);
        $q.notify({ icon: 'sym_r_auto_awesome', message: `${scene.name} is set.` });
    } catch (error) {
        $q.notify({ type: 'negative', message: error.response?.data?.message ?? `Couldn't set ${scene.name}. Try again.` });
    } finally {
        setting.value = null;
    }
};

// A new scene opens on its board, with a Start block to build it from
const create = () => {
    $q.dialog({
        title: 'New scene',
        prompt: {
            model: '',
            outlined: true,
            label: 'Name',
            isValid: (name) => name.trim().length > 0,
        },
        cancel: { flat: true, noCaps: true, label: 'Cancel' },
        ok: { unelevated: true, noCaps: true, color: 'primary', label: 'Create' },
    }).onOk(async (name) => {
        try {
            const scene = await store.dispatch('automations/create', { home_uuid: props.home_uuid, name: name.trim(), is_scene: true });

            router.visit(route('automations.edit', scene.uuid));
        } catch (error) {
            $q.notify({ type: 'negative', message: error.response?.data?.message ?? "Couldn't create the scene." });
        }
    });
};

const remove = (scene) => {
    $q.dialog({
        title: `Remove ${scene.name}?`,
        message: 'Its board is removed too, and the Scene blocks that set it set nothing.',
        cancel: { flat: true, noCaps: true, label: 'Cancel' },
        ok: { unelevated: true, noCaps: true, color: 'negative', label: 'Remove' },
    }).onOk(async () => {
        try {
            await store.dispatch('automations/remove', scene.uuid);
            $q.notify({ message: `${scene.name} removed.` });
        } catch {
            $q.notify({ type: 'negative', message: `Couldn't remove ${scene.name}. Try again.` });
        }
    });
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
                @click="create"
            />
        </header>

        <div class="scenes__grid">
            <div v-for="scene in scenes" :key="scene.uuid" class="scene-tile">
                <button
                    type="button"
                    class="scene-tile__main"
                    :disabled="setting === scene.uuid"
                    :aria-label="`Set ${scene.name}`"
                    @click="set_scene(scene)"
                >
                    <span class="scene-tile__icon tone-amber">
                        <q-spinner v-if="setting === scene.uuid" size="20px" />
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
                    class="scene-tile__more"
                    icon="sym_r_more_vert"
                    :aria-label="`More for ${scene.name}`"
                >
                    <q-menu anchor="bottom right" self="top right">
                        <q-list>
                            <q-item v-close-popup clickable v-bind="link_to(route('automations.edit', scene.uuid))">
                                <q-item-section avatar><q-icon name="sym_r_account_tree" /></q-item-section>
                                <q-item-section>Edit its board</q-item-section>
                            </q-item>
                            <q-item v-close-popup clickable @click="remove(scene)">
                                <q-item-section avatar><q-icon name="sym_r_delete" /></q-item-section>
                                <q-item-section>Remove</q-item-section>
                            </q-item>
                        </q-list>
                    </q-menu>
                </q-btn>
            </div>

            <button v-if="can_manage && !scenes.length" type="button" class="scene-tile scene-tile--new" @click="create">
                <span class="scene-tile__icon">
                    <q-icon name="sym_r_add" size="22px" />
                </span>
                <span class="scene-tile__text">
                    <span class="scene-tile__name">New scene</span>
                    <span class="scene-tile__caption">Set several devices with one tap</span>
                </span>
            </button>
        </div>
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

.scene-tile:has(.scene-tile__more) .scene-tile__main {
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

.scene-tile__more {
    position: absolute;
    right: 8px;
    color: var(--md-on-surface-variant);
}
</style>
