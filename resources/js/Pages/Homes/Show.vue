<script setup>
import { computed, ref, watch } from 'vue';
import { Head, usePage, usePoll } from '@inertiajs/vue3';
import { LocalStorage } from 'quasar';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeviceSheet from '@/Components/Devices/DeviceSheet.vue';
import DeviceTile from '@/Components/Devices/DeviceTile.vue';
import MdSwitch from '@/Components/MdSwitch.vue';
import { link_to } from '@/composables/use_link';
import { can_control, find_control, is_on, room_tone, use_device_control } from '@/composables/use_devices';

const props = defineProps({
    home: {
        type: Object,
        required: true,
    },
    homes: {
        type: Array,
        default: () => [],
    },
    rooms: {
        type: Array,
        default: () => [],
    },
    devices: {
        type: Array,
        default: () => [],
    },
    device_types: {
        type: Object,
        default: () => ({}),
    },
    abilities: {
        type: Object,
        default: () => ({}),
    },
});

const { devices, set_state, set_states } = use_device_control(() => props.devices);

// States also change from Google Assistant, so keep them fresh
usePoll(10000, { only: ['devices'] });

const first_name = usePage().props.auth.user.name.split(' ')[0];

const greeting = (() => {
    const hour = new Date().getHours();

    if (hour < 5) {
        return 'Good night';
    }

    return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
})();

// How the devices are grouped, remembered per browser
const group_by_key = 'aplink.devices.group_by';
const group_options = [
    { value: 'room', label: 'Rooms', icon: 'sym_r_meeting_room' },
    { value: 'type', label: 'Types', icon: 'sym_r_category' },
    { value: 'all', label: 'All', icon: 'sym_r_grid_view' },
];

const saved_group_by = LocalStorage.getItem(group_by_key);
const group_by = ref(group_options.some((option) => option.value === saved_group_by) ? saved_group_by : 'room');

watch(group_by, (value) => LocalStorage.set(group_by_key, value));

const type_of = (device) =>
    props.device_types[device.type] ?? { name: 'Device', group: 'Other', icon: 'sym_r_devices', tone: 'cyan' };
const room_names = computed(() => Object.fromEntries(props.rooms.map((room) => [room.id, room.name])));
const pluralize = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

// Devices that can be switched on and off right now
const switchable = (list) => list.filter((device) => can_control(device) && find_control(device, props.abilities, 'toggle'));
const count_on = (list) => list.filter((device) => device.is_online && is_on(device, props.abilities)).length;

// One chip per device type, e.g. "Lights · 2 on". Tapping a chip filters by that type.
const type_summaries = computed(() => {
    const summaries = new Map();

    for (const device of devices.value) {
        const summary = summaries.get(device.type) ?? { type: device.type, ...type_of(device), devices: [] };

        summary.devices.push(device);
        summaries.set(device.type, summary);
    }

    return [...summaries.values()].map((summary) => {
        const on = count_on(summary.devices);
        const has_switches = summary.devices.some((device) => find_control(device, props.abilities, 'toggle'));

        return {
            ...summary,
            caption: has_switches ? (on ? `${on} on` : 'All off') : pluralize(summary.devices.length, 'device'),
        };
    });
});

const type_filter = ref(null);

// The filter is dropped when its last device goes away
const active_filter = computed(() =>
    type_summaries.value.some((summary) => summary.type === type_filter.value) ? type_filter.value : null,
);

const toggle_filter = (type) => (type_filter.value = active_filter.value === type ? null : type);

const visible_devices = computed(() =>
    active_filter.value === null ? devices.value : devices.value.filter((device) => device.type === active_filter.value),
);

const sections = computed(() => {
    const list = visible_devices.value;

    if (group_by.value === 'room') {
        const room_sections = props.rooms.map((room) => ({
            key: `room-${room.id}`,
            title: room.name,
            icon: 'sym_r_meeting_room',
            tone: room_tone(room.id),
            devices: list.filter((device) => device.room_id === room.id),
        }));

        room_sections.push({
            key: 'no-room',
            title: 'Not in a room',
            icon: 'sym_r_help',
            tone: 'cyan',
            devices: list.filter((device) => !(device.room_id in room_names.value)),
        });

        return room_sections.filter((section) => section.devices.length);
    }

    if (group_by.value === 'type') {
        return type_summaries.value
            .map((summary) => ({
                key: `type-${summary.type}`,
                title: summary.group,
                icon: summary.icon,
                tone: summary.tone,
                devices: list.filter((device) => device.type === summary.type),
            }))
            .filter((section) => section.devices.length);
    }

    return [{ key: 'all', title: 'All devices', icon: 'sym_r_grid_view', tone: 'cyan', devices: list }];
});

const set_section = (section, on) =>
    set_states(
        Object.fromEntries(
            switchable(section.devices).map((device) => [device.uuid, { [find_control(device, props.abilities, 'toggle').field]: on }]),
        ),
    );

const devices_on = computed(() => count_on(devices.value));

// Device controls
const sheet_open = ref(false);
const selected_uuid = ref(null);
const selected_device = computed(() => devices.value.find((device) => device.uuid === selected_uuid.value) ?? null);

// The other devices driven by the selected device's board
const board_devices = computed(() =>
    selected_device.value
        ? devices.value.filter(
              (device) => device.board.uuid === selected_device.value.board.uuid && device.uuid !== selected_device.value.uuid,
          )
        : [],
);

const open_device = (device) => {
    selected_uuid.value = device.uuid;
    sheet_open.value = true;
};
</script>

<template>
    <AuthenticatedLayout>
        <Head :title="home.name" />

        <!-- Hero -->
        <section class="home-hero q-mb-lg">
            <div class="home-hero__content">
                <div class="home-hero__greeting">{{ greeting }}, {{ first_name }}</div>

                <div class="row items-center no-wrap q-mt-xs">
                    <q-btn flat no-caps padding="2px 10px" class="home-hero__switcher" aria-label="Switch home">
                        <span class="md-display ellipsis">{{ home.name }}</span>
                        <q-icon name="sym_r_expand_more" size="32px" class="q-ml-xs" />

                        <q-menu anchor="bottom left" self="top left" :offset="[0, 8]">
                            <q-list style="min-width: 260px" class="q-py-sm">
                                <q-item-label header class="md-label">YOUR HOMES</q-item-label>
                                <q-item
                                    v-for="other_home in homes"
                                    :key="other_home.id"
                                    v-close-popup
                                    clickable
                                    :active="other_home.id === home.id"
                                    active-class="text-primary"
                                    v-bind="link_to(route('homes.show', other_home.id))"
                                >
                                    <q-item-section avatar><q-icon name="sym_r_home" /></q-item-section>
                                    <q-item-section>{{ other_home.name }}</q-item-section>
                                    <q-item-section v-if="other_home.id === home.id" side>
                                        <q-icon name="sym_r_check" color="primary" />
                                    </q-item-section>
                                </q-item>
                                <q-separator spaced />
                                <q-item v-close-popup clickable v-bind="link_to(route('homes.create'))">
                                    <q-item-section avatar><q-icon name="sym_r_add_home" /></q-item-section>
                                    <q-item-section>Add a home</q-item-section>
                                </q-item>
                                <q-item v-close-popup clickable v-bind="link_to(route('homes.edit', home.id))">
                                    <q-item-section avatar><q-icon name="sym_r_tune" /></q-item-section>
                                    <q-item-section>Home settings</q-item-section>
                                </q-item>
                            </q-list>
                        </q-menu>
                    </q-btn>
                </div>

                <div class="home-hero__stats">
                    <div class="hero-stat">
                        <q-icon name="sym_r_lightbulb" size="20px" />
                        <strong>{{ devices_on }}</strong> on
                    </div>
                    <div class="hero-stat">
                        <q-icon name="sym_r_devices" size="20px" />
                        {{ pluralize(devices.length, 'device') }}
                    </div>
                    <div class="hero-stat">
                        <q-icon name="sym_r_meeting_room" size="20px" />
                        {{ pluralize(rooms.length, 'room') }}
                    </div>
                </div>
            </div>

            <q-btn
                round
                flat
                icon="sym_r_tune"
                class="home-hero__settings"
                aria-label="Home settings"
                v-bind="link_to(route('homes.edit', home.id))"
            />
        </section>

        <!-- No devices yet -->
        <div v-if="!devices.length" class="empty-state">
            <div class="empty-state__icon">
                <q-icon name="sym_r_devices_other" size="40px" />
            </div>
            <div class="md-title q-mt-lg">No devices yet</div>
            <div class="text-body1 text-muted q-mt-sm" style="max-width: 440px">
                Devices appear here once a board linked to your account is added to this home and connects.
            </div>
        </div>

        <template v-else>
            <div class="devices-toolbar q-mb-lg">
                <!-- Device types, e.g. "Lights · 2 on" -->
                <div class="category-chips" role="toolbar" aria-label="Filter by device type">
                    <button
                        v-for="summary in type_summaries"
                        :key="summary.type"
                        type="button"
                        class="category-chip"
                        :class="[`tone-${summary.tone ?? 'cyan'}`, { 'category-chip--selected': active_filter === summary.type }]"
                        :aria-pressed="active_filter === summary.type"
                        @click="toggle_filter(summary.type)"
                    >
                        <span class="category-chip__icon">
                            <q-icon :name="active_filter === summary.type ? 'sym_r_check' : summary.icon" size="22px" />
                        </span>
                        <span>
                            <span class="category-chip__title">{{ summary.group }}</span>
                            <span class="category-chip__caption">{{ summary.caption }}</span>
                        </span>
                    </button>
                </div>

                <!-- Material 3 segmented button -->
                <div class="segmented" role="radiogroup" aria-label="Group devices by">
                    <button
                        v-for="option in group_options"
                        :key="option.value"
                        type="button"
                        role="radio"
                        class="segmented__option"
                        :class="{ 'segmented__option--selected': group_by === option.value }"
                        :aria-checked="group_by === option.value"
                        @click="group_by = option.value"
                    >
                        <q-icon :name="group_by === option.value ? 'sym_r_check' : option.icon" size="18px" />
                        {{ option.label }}
                    </button>
                </div>
            </div>

            <div v-if="group_by === 'room' && !rooms.length && home.can_manage" class="rooms-hint q-mb-lg">
                <div class="rooms-hint__icon"><q-icon name="sym_r_meeting_room" size="24px" /></div>
                <div class="col">
                    <div class="text-weight-bold">Organize by room</div>
                    <div class="text-body2">Put your devices in rooms to find them faster.</div>
                </div>
                <q-btn unelevated no-caps class="btn-tonal" label="Add rooms" v-bind="link_to(route('homes.edit', home.id))" />
            </div>

            <section v-for="section in sections" :key="section.key" class="q-mb-xl">
                <div class="section-header q-mb-md">
                    <span class="section-header__icon" :class="`tone-${section.tone}`">
                        <q-icon :name="section.icon" size="20px" />
                    </span>
                    <div class="md-title ellipsis">{{ section.title }}</div>
                    <span class="section-header__count">{{ section.devices.length }}</span>
                    <q-space />
                    <MdSwitch
                        v-if="switchable(section.devices).length > 1"
                        :model-value="count_on(switchable(section.devices)) > 0"
                        :label="`Turn everything in ${section.title} on or off`"
                        @update:model-value="(on) => set_section(section, on)"
                    />
                </div>

                <div class="device-grid">
                    <DeviceTile
                        v-for="device in section.devices"
                        :key="device.uuid"
                        :device="device"
                        :abilities="abilities"
                        :device_type="type_of(device)"
                        :caption="group_by === 'room' ? '' : (room_names[device.room_id] ?? '')"
                        @open="open_device(device)"
                        @set-state="(changes) => set_state(device.uuid, changes)"
                    />
                </div>
            </section>
        </template>

        <DeviceSheet
            v-model="sheet_open"
            :device="selected_device"
            :abilities="abilities"
            :device_types="device_types"
            :rooms="rooms"
            :can_manage="home.can_manage"
            :board_devices="board_devices"
            @set-state="(changes) => set_state(selected_uuid, changes)"
            @open-device="(uuid) => (selected_uuid = uuid)"
        />
    </AuthenticatedLayout>
</template>

<style scoped>
/* Gradient hero with soft light blobs */
.home-hero {
    position: relative;
    overflow: hidden;
    padding: 28px 24px 24px;
    border-radius: 32px;
    background: var(--brand-gradient);
    color: #ffffff;
    box-shadow: 0 24px 48px -28px rgba(37, 99, 235, 0.7);
}

.home-hero::before,
.home-hero::after {
    content: '';
    position: absolute;
    border-radius: 50%;
    pointer-events: none;
}

.home-hero::before {
    width: 340px;
    height: 340px;
    top: -170px;
    right: -60px;
    background: radial-gradient(closest-side, rgba(255, 255, 255, 0.32), transparent);
}

.home-hero::after {
    width: 420px;
    height: 420px;
    bottom: -260px;
    left: 20%;
    background: radial-gradient(closest-side, rgba(37, 205, 230, 0.55), transparent);
}

.home-hero__content {
    position: relative;
    z-index: 1;
    min-width: 0;
}

.home-hero__greeting {
    font-size: 15px;
    font-weight: 600;
    opacity: 0.85;
}

.home-hero__switcher {
    max-width: 100%;
    margin-left: -10px;
    border-radius: 16px;
    color: #ffffff;
}

.home-hero__stats {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 20px;
}

.hero-stat {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 36px;
    padding: 0 14px;
    border-radius: 18px;
    background: rgba(255, 255, 255, 0.18);
    border: 1px solid rgba(255, 255, 255, 0.22);
    backdrop-filter: blur(8px);
    font-size: 14px;
    font-weight: 500;
}

.home-hero__settings {
    position: absolute;
    top: 16px;
    right: 16px;
    z-index: 1;
    color: #ffffff;
    background: rgba(255, 255, 255, 0.16);
}

@media (min-width: 600px) {
    .home-hero {
        padding: 36px 40px 32px;
    }

    .home-hero__settings {
        top: 24px;
        right: 24px;
    }
}

/* Category chips and the grouping share a row; the grouping wraps under them on phones */
.devices-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px 16px;
}

.category-chips {
    flex: 1 1 auto;
    min-width: 0;
    display: flex;
    gap: 10px;
    overflow-x: auto;
    padding: 4px 2px;
    scrollbar-width: none;
}

.category-chips::-webkit-scrollbar {
    display: none;
}

.category-chip {
    flex: none;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px 18px 8px 8px;
    border-radius: 28px;
    border: 0;
    background: var(--tone-container);
    color: var(--tone-on-container);
    font: inherit;
    text-align: left;
    cursor: pointer;
    transition:
        background-color 0.2s ease,
        color 0.2s ease,
        box-shadow 0.2s ease,
        transform 0.15s cubic-bezier(0.2, 0, 0, 1);
}

.category-chip:hover {
    box-shadow: 0 8px 20px -10px var(--tone-solid);
}

.category-chip:active {
    transform: scale(0.97);
}

.category-chip:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: 2px;
}

.category-chip__icon {
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--tone-solid);
    color: var(--tone-on-solid);
}

.category-chip--selected {
    background: var(--tone-solid);
    color: var(--tone-on-solid);
}

.category-chip--selected .category-chip__icon {
    background: color-mix(in srgb, var(--tone-on-solid) 22%, transparent);
}

.category-chip__title {
    display: block;
    font-size: 15px;
    font-weight: 700;
    line-height: 1.25;
}

.category-chip__caption {
    display: block;
    font-size: 13px;
    font-weight: 500;
    line-height: 1.25;
    opacity: 0.8;
}

.segmented {
    display: inline-flex;
    flex: none;
    height: 40px;
    border: 1px solid var(--md-outline);
    border-radius: 20px;
    overflow: hidden;
}

.segmented__option {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-width: 92px;
    padding: 0 14px;
    border: 0;
    background: transparent;
    color: var(--md-on-surface);
    font: inherit;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.2s ease;
}

.segmented__option + .segmented__option {
    border-left: 1px solid var(--md-outline);
}

.segmented__option:hover {
    background: color-mix(in srgb, var(--md-on-surface) 8%, transparent);
}

.segmented__option:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.segmented__option--selected,
.segmented__option--selected:hover {
    background: var(--md-secondary-container);
    color: var(--md-on-secondary-container);
}

@media (max-width: 599.98px) {
    .category-chips {
        flex-basis: 100%;
        margin: 0 -16px;
        padding: 4px 16px;
    }

    .segmented {
        width: 100%;
    }

    .segmented__option {
        flex: 1;
        min-width: 0;
    }
}

.rooms-hint {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding: 16px 20px;
    border-radius: 24px;
    background: var(--md-tertiary-container);
    color: var(--md-on-tertiary-container);
}

.rooms-hint__icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    border-radius: 14px;
    background: color-mix(in srgb, var(--md-on-tertiary-container) 12%, transparent);
}

.section-header {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 40px;
}

.section-header__icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 36px;
    height: 36px;
    border-radius: 12px;
    background: var(--tone-container);
    color: var(--tone-on-container);
}

.section-header__count {
    display: grid;
    place-items: center;
    min-width: 26px;
    height: 26px;
    padding: 0 8px;
    border-radius: 13px;
    background: var(--md-surface-container-high);
    color: var(--md-on-surface-variant);
    font-size: 13px;
    font-weight: 700;
}

.device-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

@media (min-width: 600px) {
    .device-grid {
        grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
        gap: 16px;
    }
}

.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 56px 24px;
    border-radius: 32px;
    background: var(--md-surface-container-low);
}

.empty-state__icon {
    display: grid;
    place-items: center;
    width: 88px;
    height: 88px;
    border-radius: 28px;
    background: var(--brand-gradient);
    color: #ffffff;
    box-shadow: 0 18px 40px -18px rgba(37, 99, 235, 0.8);
}
</style>
