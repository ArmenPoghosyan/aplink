<script setup>
// What happened to a device, newest first: each change of its state, when it
// was made and who made it (see use_history). Readings, like a temperature,
// aren't listed.
import { computed, onMounted, ref, watch } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import { int_to_hex } from '@/composables/use_devices';
import { VIA_ICONS, change_text, history_days, is_color, who_text } from '@/composables/use_history';
import { clock_text } from '@/composables/use_time';

const props = defineProps({
    device: {
        type: Object,
        required: true,
    },
});

const $q = useQuasar();
const store = useStore();

const abilities = computed(() => store.state.catalog.abilities);
const my_uuid = computed(() => store.state.app.user?.uuid);
const history = computed(() => store.getters['history/of'](props.device.uuid));

const loading = ref(false);

// action is fetch (the newest changes) or fetch_more (the older ones)
const load = async (action) => {
    loading.value = true;

    try {
        await store.dispatch(`history/${action}`, props.device.uuid);
    } catch {
        $q.notify({ type: 'negative', message: "Couldn't load the history." });
    } finally {
        loading.value = false;
    }
};

onMounted(() => load('fetch'));

// A change made elsewhere while it's open shows up at the top
watch(() => props.device.state, () => load('fetch'), { deep: true });

// [{ day, entries }], newest first
const days = computed(() => history_days(history.value?.changes ?? []));
</script>

<template>
    <div class="history">
        <div v-if="!history" class="history__empty">
            <q-spinner v-if="loading" size="32px" />
        </div>

        <div v-else-if="!history.changes.length" class="history__empty">
            <q-icon name="sym_r_history" size="40px" />
            <div class="md-title-small">Nothing has changed yet</div>
            <div class="text-body2 text-muted">Each change shows here: what it was, when, and who made it.</div>
        </div>

        <template v-else>
            <section v-for="group in days" :key="group.day">
                <h3 class="history__day">{{ group.day }}</h3>

                <ol class="history__entries">
                    <li v-for="entry in group.entries" :key="entry.key" class="history__entry">
                        <span class="history__icon">
                            <q-icon :name="VIA_ICONS[entry.via] ?? 'sym_r_touch_app'" size="20px" />
                        </span>

                        <div class="col" style="min-width: 0">
                            <div class="history__what">
                                <span v-for="change in entry.changes" :key="change.field" class="history__change">
                                    <span
                                        v-if="is_color(abilities, change)"
                                        class="history__swatch"
                                        :style="{ background: int_to_hex(change.value) }"
                                    />
                                    {{ change_text(device, abilities, change) }}
                                </span>
                            </div>
                            <div class="history__who ellipsis">{{ who_text(entry, my_uuid) }}</div>
                        </div>

                        <time class="history__time" :datetime="entry.at">{{ clock_text(entry.at) }}</time>
                    </li>
                </ol>
            </section>

            <div v-if="history.cursor" class="row justify-center">
                <q-btn flat no-caps label="Show older" :loading="loading" @click="load('fetch_more')" />
            </div>
        </template>
    </div>
</template>

<style scoped>
.history {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.history__empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 48px 16px;
    text-align: center;
    color: var(--md-on-surface-variant);
}

.history__day {
    margin: 0 0 6px 4px;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.4;
    color: var(--md-on-surface-variant);
}

.history__entries {
    margin: 0;
    padding: 0;
    list-style: none;
    border-radius: 20px;
    overflow: hidden;
}

.history__entry {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 12px 16px;
    background: var(--md-surface-container-low);
}

.body--dark .history__entry {
    background: var(--md-surface-container-high);
}

.history__entry + .history__entry {
    margin-top: 2px;
}

.history__icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: var(--tone-container, var(--md-surface-container-highest));
    color: var(--tone-on-container, var(--md-on-surface-variant));
}

.history__what {
    font-size: 15px;
    line-height: 1.4;
}

.history__change + .history__change::before {
    content: '·';
    margin: 0 6px;
    color: var(--md-on-surface-variant);
}

.history__swatch {
    display: inline-block;
    width: 12px;
    height: 12px;
    margin-right: 2px;
    border-radius: 50%;
    vertical-align: -1px;
    box-shadow: inset 0 0 0 1px rgb(0 0 0 / 0.15);
}

.history__who {
    font-size: 13px;
    color: var(--md-on-surface-variant);
}

.history__time {
    flex: none;
    font-size: 13px;
    font-variant-numeric: tabular-nums;
    color: var(--md-on-surface-variant);
}
</style>
