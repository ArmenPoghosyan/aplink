<script setup>
// The automations of the home on show, then its scenes. Each opens to its
// board, and runs now, or is set, on request. The home's owners switch the
// automations on or off, add new ones and remove them, and move the scenes
// between the rooms they're shown in on the dashboard.
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import MdSwitch from '@/Components/MdSwitch.vue';
import SceneMenu from '@/Components/Scenes/SceneMenu.vue';
import { link_to } from '@/composables/use_link';
import { is_at_work, use_stop_scene } from '@/composables/use_scenes';

const $q = useQuasar();
const store = useStore();

const home = computed(() => store.getters['homes/current']);
const can_manage = computed(() => Boolean(home.value?.can_manage));
const automations = computed(() => (home.value ? store.getters['automations/in_home'](home.value.uuid) : []));
const scenes = computed(() => (home.value ? store.getters['automations/scenes_in_home'](home.value.uuid) : []));

const pluralize = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

const { stopping, stop } = use_stop_scene();

const summary = computed(() => {
    const off = automations.value.filter((automation) => !automation.is_enabled).length;

    return [
        pluralize(automations.value.length, 'automation'),
        off ? `${off} off` : null,
        scenes.value.length ? pluralize(scenes.value.length, 'scene') : null,
    ]
        .filter(Boolean)
        .join(' · ');
});

// What's on its board, e.g. "2 devices · 1 condition · 1 Set State"
const board_text = (automation) => {
    const count = (type) => automation.blocks.filter((block) => block.type === type).length;

    if (!automation.blocks.length) {
        return 'Empty board';
    }

    return [
        pluralize(count('device'), 'device'),
        pluralize(count('condition'), 'condition'),
        `${count('set_state')} Set State`,
    ].join(' · ');
};

// e.g. "3 devices · Living Room"
const scene_text = (scene) => {
    const room = store.getters['homes/find_room'](scene.room_uuid);

    return [pluralize(store.getters['automations/devices_of'](scene).length, 'device'), room?.name ?? 'Not in a room'].join(' · ');
};

// A new automation or scene opens on its empty board
const create = (is_scene) => {
    $q.dialog({
        title: is_scene ? 'New scene' : 'New automation',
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
            const automation = await store.dispatch('automations/create', { home_uuid: home.value.uuid, name: name.trim(), is_scene });

            router.visit(route('automations.edit', automation.uuid));
        } catch (error) {
            $q.notify({
                type: 'negative',
                message: error.response?.data?.message ?? `Couldn't create the ${is_scene ? 'scene' : 'automation'}.`,
            });
        }
    });
};

const switch_on = async (automation, is_enabled) => {
    try {
        await store.dispatch('automations/update', { uuid: automation.uuid, changes: { is_enabled } });
    } catch {
        $q.notify({ type: 'negative', message: `Couldn't switch ${automation.name} ${is_enabled ? 'on' : 'off'}.` });
    }
};

// The automation running by hand, or the scene being set, right now, for its button's spinner
const running = ref(null);

const run_now = async (automation) => {
    running.value = automation.uuid;

    try {
        await store.dispatch('automations/run', automation.uuid);
        $q.notify(
            automation.is_scene
                ? { message: `${automation.name} is set.`, icon: 'sym_r_auto_awesome' }
                : { message: `${automation.name} ran.`, icon: 'sym_r_play_arrow' },
        );
    } catch (error) {
        $q.notify({ type: 'negative', message: error.response?.data?.message ?? `Couldn't run ${automation.name}. Try again.` });
    } finally {
        running.value = null;
    }
};

const remove = (automation) => {
    $q.dialog({
        title: `Remove ${automation.name}?`,
        message: 'Its board and everything on it is removed too.',
        cancel: { flat: true, noCaps: true, label: 'Cancel' },
        ok: { unelevated: true, noCaps: true, color: 'negative', label: 'Remove' },
    }).onOk(async () => {
        try {
            await store.dispatch('automations/remove', automation.uuid);
            $q.notify({ message: `${automation.name} removed.` });
        } catch {
            $q.notify({ type: 'negative', message: `Couldn't remove ${automation.name}. Try again.` });
        }
    });
};
</script>

<template>
    <AuthenticatedLayout title="Automations" :subtitle="summary">
        <Head title="Automations" />

        <div class="automations-page">
            <q-btn
                v-if="can_manage"
                unelevated
                no-caps
                class="btn-tonal self-start"
                icon="sym_r_add"
                label="New automation"
                @click="create(false)"
            />

            <div v-if="!automations.length" class="automations-empty">
                <q-icon name="sym_r_account_tree" size="40px" />
                <div class="md-title q-mt-md">No automations yet</div>
                <div class="text-body1 text-muted q-mt-sm">
                    An automation sets your devices when something happens, like a light that turns on when it gets warm.
                </div>
            </div>

            <div v-for="automation in automations" :key="automation.uuid" class="automation-row">
                <a class="automation-row__main" v-bind="link_to(route('automations.edit', automation.uuid))">
                    <span class="automation-row__icon tone-violet">
                        <q-icon name="sym_r_account_tree" size="24px" />
                    </span>
                    <span class="automation-row__text">
                        <span class="automation-row__name ellipsis">{{ automation.name }}</span>
                        <span class="automation-row__board ellipsis">{{ board_text(automation) }}</span>
                    </span>
                </a>

                <q-btn
                    flat
                    round
                    icon="sym_r_play_arrow"
                    :aria-label="`Run ${automation.name} now`"
                    :disable="!automation.is_enabled"
                    :loading="running === automation.uuid"
                    @click="run_now(automation)"
                >
                    <q-tooltip>{{ automation.is_enabled ? 'Run now' : 'Turn it on to run it' }}</q-tooltip>
                </q-btn>

                <MdSwitch
                    :model-value="automation.is_enabled"
                    :disabled="!can_manage"
                    :label="`${automation.name} on`"
                    @update:model-value="switch_on(automation, $event)"
                />

                <q-btn
                    v-if="can_manage"
                    flat
                    round
                    icon="sym_r_delete"
                    :aria-label="`Remove ${automation.name}`"
                    @click="remove(automation)"
                />
            </div>

            <section v-if="scenes.length || can_manage" class="scenes-section">
                <header class="scenes-section__header">
                    <div class="col">
                        <h2 class="scenes-section__title">Scenes</h2>
                        <div class="text-body2 text-muted">
                            Set several devices with one tap, on the dashboard, with Google Home or by a Scene block.
                        </div>
                    </div>
                    <q-btn
                        v-if="can_manage"
                        unelevated
                        no-caps
                        class="btn-tonal"
                        icon="sym_r_add"
                        label="New scene"
                        @click="create(true)"
                    />
                </header>

                <div v-if="!scenes.length" class="scenes-section__empty">No scenes yet.</div>

                <div v-for="scene in scenes" :key="scene.uuid" class="automation-row">
                    <a class="automation-row__main" v-bind="link_to(route('automations.edit', scene.uuid))">
                        <span class="automation-row__icon tone-amber">
                            <q-icon name="sym_r_auto_awesome" size="24px" />
                        </span>
                        <span class="automation-row__text">
                            <span class="automation-row__name ellipsis">{{ scene.name }}</span>
                            <span class="automation-row__board ellipsis">{{ scene_text(scene) }}</span>
                        </span>
                    </a>

                    <q-btn
                        flat
                        round
                        icon="sym_r_play_arrow"
                        :aria-label="`Set ${scene.name} now`"
                        :loading="running === scene.uuid"
                        @click="run_now(scene)"
                    >
                        <q-tooltip>Set now</q-tooltip>
                    </q-btn>

                    <q-btn
                        v-if="is_at_work(scene)"
                        flat
                        round
                        icon="sym_r_stop"
                        :aria-label="`Stop ${scene.name}`"
                        :loading="stopping === scene.uuid"
                        @click="stop(scene)"
                    >
                        <q-tooltip>Stop, and put its devices back as they were</q-tooltip>
                    </q-btn>

                    <q-btn v-if="can_manage" flat round icon="sym_r_more_vert" :aria-label="`More for ${scene.name}`">
                        <SceneMenu :scene="scene" />
                    </q-btn>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.automations-page {
    display: flex;
    flex-direction: column;
    gap: 12px;
    max-width: 960px;
}

.automations-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 56px 24px;
    border-radius: 28px;
    background: var(--md-surface-container-low);
    text-align: center;
}

.automations-empty .text-body1 {
    max-width: 440px;
}

.automation-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding-right: 16px;
    border-radius: 28px;
    background: var(--md-tile);
}

.automation-row__main {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 16px 8px 16px 16px;
    border-radius: inherit;
    color: inherit;
    text-decoration: none;
}

.automation-row__main:hover {
    background: color-mix(in srgb, var(--md-on-surface) 4%, transparent);
}

.automation-row__main:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.automation-row__icon {
    flex: none;
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    border-radius: 16px;
    background: var(--tone-container);
    color: var(--tone-on-container);
}

.automation-row__text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.automation-row__name {
    font-size: 16px;
    font-weight: 500;
}

.automation-row__board {
    margin-top: 2px;
    font-size: 14px;
    color: var(--md-on-surface-variant);
}

.scenes-section {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-top: 28px;
}

.scenes-section__header {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px 16px;
    margin-bottom: 4px;
}

.scenes-section__title {
    margin: 0;
    font-size: 16px;
    font-weight: 500;
    line-height: 1.4;
}

.scenes-section__empty {
    padding: 24px;
    border: 1px dashed var(--md-outline-variant);
    border-radius: 28px;
    color: var(--md-on-surface-variant);
    text-align: center;
}
</style>
