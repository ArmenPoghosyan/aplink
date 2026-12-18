<script setup>
// An automation's run history, over its board: each run that did something,
// what set it off (a device's change, a timer, the board being saved, someone
// running it) and the states it set. A timer that went off over and over, like
// a Loop's rounds, is one entry. Picking an entry lights up the blocks that
// acted in it.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import { days_text, duration_text, time_text } from '@/composables/use_automations';
import { value_text } from '@/composables/use_devices';
import { clock_text, day_text } from '@/composables/use_time';

const props = defineProps({
    automation: {
        type: Object,
        required: true,
    },
    // How many runs the open board has been told of: each one refreshes the list
    ran: {
        type: Number,
        default: 0,
    },
});

const emit = defineEmits(['show', 'close']);

const $q = useQuasar();
const store = useStore();

const abilities = computed(() => store.state.catalog.abilities);
const my_uuid = computed(() => store.state.app.user?.uuid);
const history = computed(() => store.getters['runs/of'](props.automation.uuid));

const loading = ref(false);

// action is fetch (the latest runs) or fetch_more (the earlier ones)
const load = async (action) => {
    loading.value = true;

    try {
        await store.dispatch(`runs/${action}`, props.automation.uuid);
    } catch {
        $q.notify({ type: 'negative', message: "Couldn't load the run history." });
    } finally {
        loading.value = false;
    }
};

onMounted(() => load('fetch'));

// A Loop may run every second: the runs of a few seconds come in one refresh
const REFRESH_AFTER_MS = 2000;
let refresh = null;

watch(
    () => props.ran,
    () => {
        refresh ??= setTimeout(() => {
            refresh = null;
            load('fetch');
        }, REFRESH_AFTER_MS);
    },
);

onBeforeUnmount(() => clearTimeout(refresh));

// [{ day, runs }], the latest first
const days = computed(() =>
    (history.value?.runs ?? []).reduce((result, run) => {
        const day = day_text(run.at);

        if (result.at(-1)?.day !== day) {
            result.push({ day, runs: [] });
        }

        result.at(-1).runs.push(run);

        return result;
    }, []),
);

const device_of = (uuid) => store.getters['devices/find'](uuid);

// e.g. "On", "Brightness 60%", "Temperature 26°C"
const state_text = (device, field, value) => {
    const ability = abilities.value[field] ? { field, ...abilities.value[field] } : null;

    if (!ability?.control) {
        return `${field} ${value}`;
    }

    if (ability.control.type === 'toggle') {
        return value ? 'On' : 'Off';
    }

    return `${ability.control.label} ${value_text(device ?? {}, ability, value)}`;
};

// e.g. "Lamp: On, Brightness 60%"
const device_states_text = (uuid, name, state) =>
    `${name ?? 'A removed device'}: ${Object.entries(state)
        .map(([field, value]) => state_text(device_of(uuid), field, value))
        .join(', ')}`;

const TIMER_ICONS = { every: 'sym_r_update', at: 'sym_r_alarm', between: 'sym_r_schedule', sleep: 'sym_r_hourglass_top', loop: 'sym_r_repeat' };

// What set the run off: { icon, text }
const cause_of = (run) => {
    switch (run.cause) {
        case 'change':
            return {
                icon: 'sym_r_sensors',
                text: device_states_text(run.device?.uuid, device_of(run.device?.uuid)?.name ?? run.device?.name, run.changed),
            };

        case 'timer': {
            const block = props.automation.blocks.find((candidate) => candidate.id === run.block_id);
            const icon = TIMER_ICONS[block?.type] ?? 'sym_r_schedule';

            switch (block?.type) {
                case 'every':
                    return { icon, text: `Every ${duration_text(block.data)}` };
                case 'at':
                    return { icon, text: `At ${time_text(block.data)} · ${days_text(block.data.days)}` };
                case 'between':
                    return { icon, text: `Between ${time_text(block.data.from)} and ${time_text(block.data.to)}: it turned` };
                case 'sleep':
                    return { icon, text: `A sleep of ${duration_text(block.data)} ended` };
                case 'loop':
                    return { icon, text: `A loop, every ${duration_text(block.data)}` };
                default:
                    return { icon, text: 'A timer went off' };
            }
        }

        case 'run_now': {
            const person = !run.user ? 'someone who has left' : run.user.uuid === my_uuid.value ? 'you' : run.user.name;

            return props.automation.is_scene
                ? { icon: 'sym_r_auto_awesome', text: `Set by ${person}` }
                : { icon: 'sym_r_play_arrow', text: `Run now by ${person}` };
        }

        case 'scene_block':
            return { icon: 'sym_r_auto_awesome', text: 'Set by a Scene block' };

        case 'stopped': {
            const person = !run.user ? 'someone who has left' : run.user.uuid === my_uuid.value ? 'you' : run.user.name;

            return { icon: 'sym_r_stop_circle', text: `Stopped by ${person}: its devices put back` };
        }

        default:
            return { icon: 'sym_r_save', text: 'The board was saved' };
    }
};

// What the run set, e.g. "Lamp: On, Brightness 60% · Fan: Off"
const did_text = (run) => {
    const devices = Object.entries(run.states);

    if (!devices.length) {
        return 'No states set';
    }

    return devices.map(([uuid, state]) => device_states_text(uuid, device_of(uuid)?.name, state)).join(' · ');
};

// e.g. "14:32", or "14:00–14:05 · 300 times"
const when_text = (run) =>
    run.rounds > 1 ? `${clock_text(run.started_at)}–${clock_text(run.at)} · ${run.rounds} times` : clock_text(run.at);
</script>

<template>
    <aside class="run-history" aria-label="Run history">
        <header class="run-history__header">
            <q-icon name="sym_r_history" size="22px" />
            <div class="md-title-small col">Run history</div>
            <q-btn flat round dense icon="sym_r_close" aria-label="Close the run history" @click="emit('close')" />
        </header>

        <div class="run-history__body">
            <div v-if="!history" class="run-history__empty">
                <q-spinner v-if="loading" size="28px" />
            </div>

            <div v-else-if="!history.runs.length" class="run-history__empty">
                <div class="md-title-small">No runs yet</div>
                <div class="text-body2 text-muted">
                    Each time the automation does something, it shows here: what set it off and what it changed.
                </div>
            </div>

            <template v-else>
                <section v-for="group in days" :key="group.day">
                    <h3 class="run-history__day">{{ group.day }}</h3>

                    <ol class="run-history__runs">
                        <li v-for="run in group.runs" :key="run.id">
                            <button type="button" class="run-history__run" @click="emit('show', run.acted)">
                                <span class="run-history__icon">
                                    <q-icon :name="cause_of(run).icon" size="18px" />
                                </span>

                                <span class="col" style="min-width: 0">
                                    <span class="run-history__cause">{{ cause_of(run).text }}</span>
                                    <span class="run-history__did">{{ did_text(run) }}</span>
                                    <span class="run-history__when">{{ when_text(run) }}</span>
                                </span>
                            </button>
                            <q-tooltip anchor="center left" self="center right">Light up its blocks</q-tooltip>
                        </li>
                    </ol>
                </section>

                <div v-if="history.cursor" class="row justify-center">
                    <q-btn flat no-caps label="Show earlier" :loading="loading" @click="load('fetch_more')" />
                </div>
            </template>
        </div>
    </aside>
</template>

<style scoped>
/* Over the board's right side; the whole board on a phone */
.run-history {
    position: absolute;
    top: 8px;
    right: 8px;
    bottom: 8px;
    z-index: 6;
    display: flex;
    flex-direction: column;
    width: min(360px, calc(100% - 16px));
    border-radius: 16px;
    background: var(--md-surface);
    box-shadow: 0 4px 24px rgb(0 0 0 / 0.16);
}

.body--dark .run-history {
    background: var(--md-surface-container);
}

.run-history__header {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 8px 8px 16px;
    color: var(--md-on-surface);
}

.run-history__body {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 16px;
    overflow-y: auto;
    padding: 4px 12px 16px;
}

.run-history__empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 40px 12px;
    text-align: center;
}

.run-history__day {
    margin: 0 0 6px 4px;
    font-size: 13px;
    font-weight: 500;
    line-height: 1.4;
    color: var(--md-on-surface-variant);
}

.run-history__runs {
    margin: 0;
    padding: 0;
    list-style: none;
    border-radius: 16px;
    overflow: hidden;
}

.run-history__runs li + li {
    margin-top: 2px;
}

.run-history__run {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    width: 100%;
    padding: 10px 12px;
    border: 0;
    background: var(--md-surface-container-low);
    color: var(--md-on-surface);
    font: inherit;
    text-align: left;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.body--dark .run-history__run {
    background: var(--md-surface-container-high);
}

.run-history__run:hover,
.run-history__run:focus-visible {
    background: var(--md-surface-container-highest);
}

.run-history__icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: var(--md-secondary-container);
    color: var(--md-on-secondary-container);
}

.run-history__cause,
.run-history__did,
.run-history__when {
    display: block;
}

.run-history__cause {
    font-size: 14px;
    font-weight: 500;
    line-height: 1.4;
}

.run-history__did {
    font-size: 13px;
    line-height: 1.4;
}

.run-history__when {
    margin-top: 2px;
    font-size: 12px;
    color: var(--md-on-surface-variant);
}
</style>
