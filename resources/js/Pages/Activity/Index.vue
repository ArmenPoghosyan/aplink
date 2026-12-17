<script setup>
// What happened in the home on show, newest first: each change of its devices'
// states, which device, when, and who made it (see use_history). Readings,
// like a temperature, are left out: each device's charts show them. A change
// made while it's open shows up at the top.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { int_to_hex, tone_of } from '@/composables/use_devices';
import { VIA_ICONS, change_text, history_days, is_color, who_text } from '@/composables/use_history';
import { clock_text } from '@/composables/use_time';

const $q = useQuasar();
const store = useStore();

const home = computed(() => store.getters['homes/current']);
const abilities = computed(() => store.state.catalog.abilities);
const my_uuid = computed(() => store.state.app.user?.uuid);
const activity = computed(() => (home.value ? store.getters['activity/of'](home.value.uuid) : null));

const loading = ref(false);

// action is fetch (the newest changes) or fetch_more (the older ones)
const load = async (action) => {
    if (!home.value) {
        return;
    }

    loading.value = true;

    try {
        await store.dispatch(`activity/${action}`, home.value.uuid);
    } catch {
        $q.notify({ type: 'negative', message: "Couldn't load the activity." });
    } finally {
        loading.value = false;
    }
};

watch(() => home.value?.uuid, () => load('fetch'), { immediate: true });

// A change made while it's open shows up at the top, once the devices have
// been still for a moment, so a slider being dragged is one fetch
const REFRESH_AFTER_MS = 1500;
let refresh = null;

watch(
    () => store.getters['devices/in_home'](home.value?.uuid).map((device) => device.state),
    () => {
        clearTimeout(refresh);
        refresh = setTimeout(() => load('fetch'), REFRESH_AFTER_MS);
    },
    { deep: true },
);

onBeforeUnmount(() => clearTimeout(refresh));

// [{ day, entries }], newest first
const days = computed(() => history_days(activity.value?.changes ?? []));

// The device as the store has it, for its icon, colour and modes' names;
// the change's own name for it once it's gone
const device_of = (entry) => store.getters['devices/find'](entry.device.uuid);
const type_of = (entry) => (device_of(entry) ? store.getters['catalog/type_of'](device_of(entry)) : null);
const tone = (entry) => (device_of(entry) ? tone_of(device_of(entry), type_of(entry)) : 'slate');
const icon = (entry) => type_of(entry)?.icon ?? 'sym_r_devices_other';
const changes_text = (entry, change) => change_text(device_of(entry) ?? { modes: {} }, abilities.value, change);
</script>

<template>
    <AuthenticatedLayout title="Activity" :subtitle="home ? `Who changed what in ${home.name}` : ''">
        <Head title="Activity" />

        <div class="activity">
            <div v-if="!activity" class="activity__empty">
                <q-spinner v-if="loading" size="32px" />
            </div>

            <div v-else-if="!activity.changes.length" class="activity__empty">
                <q-icon name="sym_r_history" size="40px" />
                <div class="md-title">Nothing has changed yet</div>
                <div class="text-body1 text-muted">
                    Each change of your devices shows here: what it was, when, and who made it.
                </div>
            </div>

            <template v-else>
                <section v-for="group in days" :key="group.day">
                    <h2 class="activity__day">{{ group.day }}</h2>

                    <ol class="activity__entries">
                        <li v-for="entry in group.entries" :key="entry.key" class="activity__entry">
                            <span class="activity__icon" :class="`tone-${tone(entry)}`">
                                <q-icon :name="icon(entry)" size="20px" />
                            </span>

                            <div class="col" style="min-width: 0">
                                <div class="activity__what">
                                    <span class="activity__device">{{ device_of(entry)?.name ?? entry.device.name }}</span>
                                    <span v-for="change in entry.changes" :key="change.field" class="activity__change">
                                        <span
                                            v-if="is_color(abilities, change)"
                                            class="activity__swatch"
                                            :style="{ background: int_to_hex(change.value) }"
                                        />
                                        {{ changes_text(entry, change) }}
                                    </span>
                                </div>
                                <div class="activity__who">
                                    <q-icon :name="VIA_ICONS[entry.via] ?? 'sym_r_touch_app'" size="16px" />
                                    <span class="ellipsis">{{ who_text(entry, my_uuid) }}</span>
                                </div>
                            </div>

                            <time class="activity__time" :datetime="entry.at">{{ clock_text(entry.at) }}</time>
                        </li>
                    </ol>
                </section>

                <div v-if="activity.cursor" class="row justify-center">
                    <q-btn flat no-caps label="Show older" :loading="loading" @click="load('fetch_more')" />
                </div>
            </template>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.activity {
    display: flex;
    flex-direction: column;
    gap: 24px;
    max-width: 760px;
}

.activity__empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 56px 24px;
    border-radius: 28px;
    background: var(--md-surface-container-low);
    text-align: center;
    color: var(--md-on-surface-variant);
}

.activity__day {
    margin: 0 0 8px 4px;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.4;
    color: var(--md-on-surface-variant);
}

.activity__entries {
    margin: 0;
    padding: 0;
    list-style: none;
    border-radius: 24px;
    overflow: hidden;
}

.activity__entry {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 14px 20px 14px 16px;
    background: var(--md-tile);
}

.activity__entry + .activity__entry {
    margin-top: 2px;
}

.activity__icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--tone-container);
    color: var(--tone-on-container);
}

.activity__what {
    font-size: 15px;
    line-height: 1.4;
}

.activity__device {
    font-weight: 500;
    margin-right: 8px;
}

.activity__change + .activity__change::before {
    content: '·';
    margin: 0 6px;
    color: var(--md-on-surface-variant);
}

.activity__swatch {
    display: inline-block;
    width: 12px;
    height: 12px;
    margin-right: 2px;
    border-radius: 50%;
    vertical-align: -1px;
    box-shadow: inset 0 0 0 1px rgb(0 0 0 / 0.15);
}

.activity__who {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 2px;
    font-size: 13px;
    color: var(--md-on-surface-variant);
}

.activity__time {
    flex: none;
    font-size: 13px;
    font-variant-numeric: tabular-nums;
    color: var(--md-on-surface-variant);
}
</style>
