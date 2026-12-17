<script setup>
// What happened to a device, newest first: each change of its state, when it
// was made and who made it (someone in the app, through Google Home or an
// assistant, an automation, or the device itself). Changes made together are
// one entry. Readings, like a temperature, aren't listed.
import { computed, onMounted, ref, watch } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import { int_to_hex, value_text } from '@/composables/use_devices';
import { clock_text, day_text } from '@/composables/use_time';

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

const made_together = (a, b) =>
    a.at === b.at && a.via === b.via && a.user?.uuid === b.user?.uuid && a.automation?.uuid === b.automation?.uuid;

// [{ day, entries: [{ key, at, via, user, automation, changes }] }], newest first
const days = computed(() => {
    const result = [];

    (history.value?.changes ?? []).forEach((change, index) => {
        const day = day_text(change.at);

        if (result.at(-1)?.day !== day) {
            result.push({ day, entries: [] });
        }

        const entries = result.at(-1).entries;
        const last = entries.at(-1);

        if (last && made_together(last, change)) {
            last.changes.push(change);
        } else {
            entries.push({ ...change, key: index, changes: [change] });
        }
    });

    return result;
});

const ability_of = (field) => (abilities.value[field] ? { field, ...abilities.value[field] } : null);

const is_color = (change) => ability_of(change.field)?.control?.type === 'color';

// e.g. "Turned on", "Brightness 40%", "Effect Rainbow"
const change_text = (change) => {
    const ability = ability_of(change.field);

    if (!ability?.control) {
        return `${change.field} ${change.value}`;
    }

    if (ability.control.type === 'toggle') {
        return change.value ? 'Turned on' : 'Turned off';
    }

    return `${ability.control.label} ${value_text(props.device, ability, change.value)}`;
};

const VIA_ICONS = {
    app: 'sym_r_person',
    google: 'sym_r_home',
    assistant: 'sym_r_smart_toy',
    automation: 'sym_r_account_tree',
    device: 'sym_r_touch_app',
};

// e.g. "You", "Ann, through Google Home", "Automation “Warm evening”"
const who_text = (entry) => {
    const person = !entry.user ? 'Someone who has left' : entry.user.uuid === my_uuid.value ? 'You' : entry.user.name;

    switch (entry.via) {
        case 'app':
            return person;
        case 'google':
            return `${person}, through Google Home`;
        case 'assistant':
            return `${person}, through an assistant`;
        case 'automation':
            return entry.automation ? `Automation “${entry.automation.name}”` : 'An automation that was deleted';
        default:
            return 'The device itself';
    }
};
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
                                        v-if="is_color(change)"
                                        class="history__swatch"
                                        :style="{ background: int_to_hex(change.value) }"
                                    />
                                    {{ change_text(change) }}
                                </span>
                            </div>
                            <div class="history__who ellipsis">{{ who_text(entry) }}</div>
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
