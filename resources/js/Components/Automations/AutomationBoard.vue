<script setup>
// An automation's board, as it was left: blocks to add, move, wire together
// and remove, on a grid they can snap to. A moment after the last change the
// whole board is saved: its name and whether it's on, the blocks with their
// settings and places, the wires, where it was scrolled and zoomed to, and the
// grid snap. Only the home's owners change it, the others in the home see it.
// It can go full screen. Groups outline blocks with a title and a description,
// and moving a group moves the blocks inside it. Changes can be undone and
// redone, and picked blocks copied and pasted, also into another board. While
// it's open it shows the automation at work: what acts lights up, and what
// waits counts down. A scene's board is the same, set by hand only: it has no
// On switch and no blocks that go by the clock, and Run now sets it.
import { computed, markRaw, onBeforeUnmount, onMounted, provide, reactive, ref, toRef, watch } from 'vue';
import { Panel, VueFlow, isMacOs, useVueFlow } from '@vue-flow/core';
import { Background } from '@vue-flow/background';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';
import '@vue-flow/core/dist/style.css';
import AdjustBlock from '@/Components/Automations/AdjustBlock.vue';
import AtBlock from '@/Components/Automations/AtBlock.vue';
import BetweenBlock from '@/Components/Automations/BetweenBlock.vue';
import BoardWire from '@/Components/Automations/BoardWire.vue';
import ConditionBlock from '@/Components/Automations/ConditionBlock.vue';
import DeviceBlock from '@/Components/Automations/DeviceBlock.vue';
import EveryBlock from '@/Components/Automations/EveryBlock.vue';
import GroupBlock from '@/Components/Automations/GroupBlock.vue';
import LogicBlock from '@/Components/Automations/LogicBlock.vue';
import LoopBlock from '@/Components/Automations/LoopBlock.vue';
import NotBlock from '@/Components/Automations/NotBlock.vue';
import RunHistory from '@/Components/Automations/RunHistory.vue';
import SetStateBlock from '@/Components/Automations/SetStateBlock.vue';
import SceneBlock from '@/Components/Automations/SceneBlock.vue';
import SleepBlock from '@/Components/Automations/SleepBlock.vue';
import StartBlock from '@/Components/Automations/StartBlock.vue';
import SwitchBlock from '@/Components/Automations/SwitchBlock.vue';
import MdSwitch from '@/Components/MdSwitch.vue';
import { COMPARING, GRID, block_defaults, block_id, can_wire } from '@/composables/use_automations';
import { copy_blocks, pasted_blocks } from '@/composables/use_board_clipboard';
import { use_board_history } from '@/composables/use_board_history';
import { link_to } from '@/composables/use_link';
import { is_at_work, use_stop_scene } from '@/composables/use_scenes';
import { listen } from '@/store/live';

const props = defineProps({
    // As the store has it when the board opens. The board keeps its own copy from then on.
    automation: {
        type: Object,
        required: true,
    },
    editable: {
        type: Boolean,
        default: false,
    },
});

const $q = useQuasar();
const store = useStore();

// Set only by hand, a scene has no On switch, and no Start, Every or At
// blocks: setting it sets off its blocks that nothing is wired into
const is_scene = props.automation.is_scene;
const TRIGGERS = ['start', 'every', 'at'];

// While a scene's Sleeps or Loops are at work, it can be stopped
const { stopping, stop } = use_stop_scene();

provide('editable', toRef(props, 'editable'));
provide(
    'home_uuid',
    computed(() => props.automation.home_uuid),
);
provide(
    'automation_uuid',
    computed(() => props.automation.uuid),
);

// The automation at work, as the server tells the open board: the blocks that act
// and the outputs a run goes along light up for a moment, and the blocks that
// wait (an Every, a Sleep, a Loop) count down to when they fire next
const LIT_MS = 1500;

// How many of the latest runs keep each block id, or "<block id>.<output>", lit
const lit = reactive(new Map());

function light_up(keys) {
    for (const key of keys) {
        lit.set(key, (lit.get(key) ?? 0) + 1);

        setTimeout(() => {
            if (lit.get(key) > 1) {
                lit.set(key, lit.get(key) - 1);
            } else {
                lit.delete(key);
            }
        }, LIT_MS);
    }
}

// The time, to the second, for the countdowns
const now = ref(Date.now());
const ticking = setInterval(() => (now.value = Date.now()), 1000);

provide('activity', {
    is_lit: (key) => lit.has(key),
    // When the block fires next, in ms, or null while it doesn't wait
    due: (id) => {
        const at = props.automation.timers?.[id];

        return at ? Date.parse(at) : null;
    },
    now,
});

// The run history over the board, refreshed as the runs come
const history_open = ref(false);
const runs_seen = ref(0);

const stop_listening = listen(`automations.${props.automation.uuid}`, {
    'automation.ran': ({ acted, passed, timers }) => {
        store.commit('automations/set_timers', { uuid: props.automation.uuid, timers });
        light_up([...acted, ...passed]);
        runs_seen.value++;
    },
});

onBeforeUnmount(() => {
    stop_listening();
    clearInterval(ticking);
});

const node_types = {
    device: markRaw(DeviceBlock),
    condition: markRaw(ConditionBlock),
    switch: markRaw(SwitchBlock),
    and: markRaw(LogicBlock),
    or: markRaw(LogicBlock),
    not: markRaw(NotBlock),
    between: markRaw(BetweenBlock),
    set_state: markRaw(SetStateBlock),
    adjust: markRaw(AdjustBlock),
    scene: markRaw(SceneBlock),
    start: markRaw(StartBlock),
    every: markRaw(EveryBlock),
    at: markRaw(AtBlock),
    sleep: markRaw(SleepBlock),
    loop: markRaw(LoopBlock),
    group: markRaw(GroupBlock),
};

// The blocks the Logic and Timing buttons add, each with what it does
const block_menus = [
    {
        label: 'Logic',
        icon: 'sym_r_rule',
        blocks: [
            { type: 'condition', icon: 'sym_r_rule', label: 'Condition', caption: "Compares a device's state with a value" },
            { type: 'switch', icon: 'sym_r_alt_route', label: 'Switch', caption: 'Picks the first case the state matches, or Default' },
            { type: 'and', icon: 'sym_r_join_inner', label: 'AND', caption: 'On while all wired into it is on' },
            { type: 'or', icon: 'sym_r_join_full', label: 'OR', caption: 'On while any of it is on' },
            { type: 'not', icon: 'sym_r_block', label: 'NOT', caption: 'On while what’s wired into it is off' },
        ],
    },
    {
        label: 'Timing',
        icon: 'sym_r_schedule',
        blocks: [
            { type: 'start', icon: 'sym_r_play_arrow', label: 'Start', caption: 'Fires each time the automation is run by hand' },
            { type: 'every', icon: 'sym_r_update', label: 'Every', caption: 'Fires every so many seconds, minutes or hours' },
            { type: 'at', icon: 'sym_r_alarm', label: 'At', caption: 'Fires at a time of day, or at sunrise or sunset' },
            { type: 'between', icon: 'sym_r_schedule', label: 'Between', caption: 'On within a window of the day, like 22:00 to 06:00' },
            { type: 'sleep', icon: 'sym_r_hourglass_top', label: 'Sleep', caption: 'Waits a while, then fires on' },
            { type: 'loop', icon: 'sym_r_repeat', label: 'Loop', caption: 'Repeats a job until a state holds, or on and on' },
        ],
    },
];
// A scene's menus have no blocks that set it off
const menus = is_scene
    ? block_menus.map((menu) => ({ ...menu, blocks: menu.blocks.filter((block) => !TRIGGERS.includes(block.type)) }))
    : block_menus;

const edge_types = { wire: markRaw(BoardWire) };

const {
    nodes,
    edges,
    viewport,
    addNodes,
    addEdges,
    removeEdges,
    findNode,
    updateNode,
    getHandleConnections,
    screenToFlowCoordinate,
    zoomIn,
    zoomOut,
    fitView,
    onConnect,
    onNodeDragStart,
    onNodeDrag,
    onNodeDragStop,
    selectionKeyCode,
    setNodes,
    setEdges,
    removeSelectedElements,
} = useVueFlow();

// Dragging on the empty board moves it. With Ctrl (⌘ on a Mac) held, it draws a
// box that picks every block wholly inside it, and a click adds a block to the
// picked ones, to move or remove them together. Set here rather than as the
// board's prop, which Vue Flow declares only for true or false.
selectionKeyCode.value = isMacOs() ? 'Meta' : 'Control';

// The blocks and wires as they're saved
const saved_blocks = (blocks) =>
    blocks.map(({ id, type, position, data }) => ({
        id,
        type,
        position: { x: Math.round(position.x), y: Math.round(position.y) },
        data,
    }));

const saved_wires = (wires) =>
    wires.map(({ id, source, sourceHandle, target, targetHandle }) => ({
        id,
        source,
        sourceHandle: sourceHandle ?? null,
        target,
        targetHandle: targetHandle ?? null,
    }));

// The board as it's saved, as text, so two boards compare at a glance
const serialize = ({ blocks, wires, view, name, is_enabled, snap }) =>
    JSON.stringify({
        name,
        is_enabled,
        blocks: saved_blocks(blocks),
        wires: saved_wires(wires),
        viewport: { x: Math.round(view.x), y: Math.round(view.y), zoom: Math.round(view.zoom * 1000) / 1000 },
        snap,
    });

// What undo and redo go back and forth between: the blocks and the wires, as text
const content_of = (blocks, wires) => JSON.stringify({ blocks: saved_blocks(blocks), wires: saved_wires(wires) });

// The board's own copies, as it changes them in place
const copy = (value) => JSON.parse(JSON.stringify(value));

// Groups lie under the other blocks and the wires, also when they're picked
// (Vue Flow lifts a picked block by 1000)
const GROUP_Z = -2000;
const layered = (block) => (block.type === 'group' ? { ...block, zIndex: GROUP_Z } : block);

const start_blocks = copy(props.automation.blocks).map(layered);
const start_wires = copy(props.automation.wires).map((wire) => ({ ...wire, type: 'wire' }));
const start_view = props.automation.viewport ?? { x: 0, y: 0, zoom: 1 };

const name = ref(props.automation.name);
const is_enabled = ref(props.automation.is_enabled);
const snap = ref(props.automation.snap);

provide('snap', snap);

// Undo and redo. A drag is one step, from where the blocks were picked up to
// where they were let go.
let moving = false;

const { can_undo, can_redo, undo, redo, commit } = use_board_history({
    content: computed(() => content_of(nodes.value, edges.value)),
    initial: content_of(start_blocks, start_wires),
    restore: ({ blocks, wires }) => {
        setNodes(blocks.map(layered));
        setEdges(wires.map((wire) => ({ ...wire, type: 'wire' })));
    },
    is_moving: () => moving,
});

const board = computed(() =>
    serialize({
        blocks: nodes.value,
        wires: edges.value,
        view: viewport.value,
        // An empty name keeps the one it had
        name: name.value.trim() || props.automation.name,
        is_enabled: is_enabled.value,
        snap: snap.value,
    }),
);

// Saving: a moment after the last change, one request at a time
const SAVE_AFTER_MS = 800;

// saved, waiting, saving or failed
const status = ref('saved');
const error_message = ref('');

let saved = serialize({ ...props.automation, blocks: start_blocks, wires: start_wires, view: start_view });
let timer = null;
let saving = false;
let open = true;

async function save() {
    clearTimeout(timer);

    // The save on its way saves again once it's back, if the board changed meanwhile
    if (saving) {
        return;
    }

    const sending = board.value;

    if (sending === saved) {
        status.value = 'saved';
        return;
    }

    saving = true;
    status.value = 'saving';

    try {
        await store.dispatch('automations/update', { uuid: props.automation.uuid, changes: JSON.parse(sending) });
        saved = sending;
    } catch (error) {
        status.value = 'failed';
        error_message.value = error.response?.data?.message ?? "Couldn't save the automation.";
        return;
    } finally {
        saving = false;
    }

    // Once the board is closed, what's left of it is no longer what was on it
    if (open && board.value !== saved) {
        save();
    } else {
        status.value = 'saved';
    }
}

watch(board, (now) => {
    if (!props.editable) {
        return;
    }

    if (now === saved) {
        status.value = saving ? 'saving' : 'saved';
        return;
    }

    status.value = 'waiting';
    clearTimeout(timer);
    timer = setTimeout(save, SAVE_AFTER_MS);
});

// Leaving the page saves what's still waiting
onBeforeUnmount(() => {
    if (props.editable && board.value !== saved) {
        save();
    }

    open = false;
});

const status_text = computed(() => {
    if (!props.editable) {
        return 'Only the home’s owners can change it';
    }

    return {
        saved: 'All changes saved',
        waiting: 'Saving…',
        saving: 'Saving…',
        failed: error_message.value,
    }[status.value];
});

// Run now: what holds as the devices are now runs, and the Start blocks fire.
// The board is saved first, so it runs as it's shown.
const running = ref(false);

const run_now_hint = computed(() => {
    if (!is_enabled.value) {
        return 'Turn it on to run it';
    }

    if (status.value !== 'saved') {
        return 'Saving…';
    }

    return is_scene ? 'Set the scene, as the devices are now' : 'Do what holds now, and fire the Start blocks';
});

async function run_now() {
    running.value = true;

    try {
        await store.dispatch('automations/run', props.automation.uuid);
        $q.notify(
            is_scene
                ? { message: `${props.automation.name} is set.`, icon: 'sym_r_auto_awesome' }
                : { message: `${props.automation.name} ran.`, icon: 'sym_r_play_arrow' },
        );
    } catch (error) {
        $q.notify({ type: 'negative', message: error.response?.data?.message ?? "Couldn't run it. Try again." });
    } finally {
        running.value = false;
    }
}

// A Condition, a Switch or a Loop compares one state: a new state wired into
// it takes the old one's place, and what else is wired into it stays. A NOT
// takes the opposite of one thing: what's wired into it anew takes its place.
const is_device = (id) => findNode(id)?.type === 'device';

function replaced_by(connection) {
    const target = findNode(connection.target)?.type;
    const wired = getHandleConnections({ nodeId: connection.target, type: 'target', id: 'in' });

    if (target === 'not') {
        return wired;
    }

    return COMPARING.includes(target) && is_device(connection.source) ? wired.filter(({ source }) => is_device(source)) : [];
}

onConnect((connection) => {
    removeEdges(replaced_by(connection).map(({ edgeId }) => edgeId));

    addEdges({
        ...connection,
        id: `${connection.source}.${connection.sourceHandle}-${connection.target}`,
        type: 'wire',
    });
});

// Moving a group moves the blocks that are wholly inside it, by as much as the
// block being dragged moves. Blocks dragged along anyway are left to Vue Flow.
const is_inside = (block, group) =>
    block.position.x >= group.position.x &&
    block.position.y >= group.position.y &&
    block.position.x + block.dimensions.width <= group.position.x + group.dimensions.width &&
    block.position.y + block.dimensions.height <= group.position.y + group.dimensions.height;

let carried = [];
let grabbed_from = null;

onNodeDragStart(({ node, nodes: dragged }) => {
    moving = true;

    const groups = dragged.filter((block) => block.type === 'group');
    const dragged_ids = new Set(dragged.map((block) => block.id));

    grabbed_from = { ...node.position };
    carried = nodes.value
        .filter((block) => !dragged_ids.has(block.id) && groups.some((group) => is_inside(block, group)))
        .map((block) => ({ id: block.id, from: { ...block.position } }));
});

onNodeDrag(({ node }) => {
    const moved = { x: node.position.x - grabbed_from.x, y: node.position.y - grabbed_from.y };

    for (const { id, from } of carried) {
        updateNode(id, { position: { x: from.x + moved.x, y: from.y + moved.y } });
    }
});

onNodeDragStop(() => {
    carried = [];
    moving = false;
    commit();
});

// Full screen: the board covers the page, and where the browser lets it, the
// browser's own bars go too. The whole page goes full screen rather than the
// board, so its menus and pickers still open over it.
const full_screen = ref(false);

function toggle_full_screen() {
    full_screen.value = !full_screen.value;

    // Not every phone lets a page go full screen: there the board still covers it
    const browser = full_screen.value ? $q.fullscreen.request() : $q.fullscreen.exit();

    browser.catch(() => {});
}

// Esc ends the browser's full screen, and the board's with it
watch(
    () => $q.fullscreen.isActive,
    (active) => {
        if (!active) {
            full_screen.value = false;
        }
    },
);

onBeforeUnmount(() => {
    if ($q.fullscreen.isActive) {
        $q.fullscreen.exit().catch(() => {});
    }
});

// The home's devices, to add to the board
const devices = computed(() => store.getters['devices/in_home'](props.automation.home_uuid));
const rooms = computed(() => store.getters['homes/rooms_of'](props.automation.home_uuid));
const icon_of = (device) => store.getters['catalog/type_of'](device).icon;

// The menu lists them by room, then those without a room. A home without
// rooms lists them all under no heading. Rooms without devices are left out.
const device_sections = computed(() => {
    const room_uuids = new Set(rooms.value.map((room) => room.uuid));
    const without_room = devices.value.filter((device) => !room_uuids.has(device.room_uuid));

    const sections = [
        ...rooms.value.map((room) => ({
            key: room.uuid,
            name: room.name,
            devices: devices.value.filter((device) => device.room_uuid === room.uuid),
        })),
        { key: 'no-room', name: rooms.value.length ? 'Not in a room' : '', devices: without_room },
    ];

    return sections.filter((section) => section.devices.length);
});

const board_el = ref(null);
let added = 0;

const to_grid = (value) => (snap.value ? Math.round(value / GRID) * GRID : value);
const grid_down = (value) => (snap.value ? Math.floor(value / GRID) * GRID : Math.round(value));
const grid_up = (value) => (snap.value ? Math.ceil(value / GRID) * GRID : Math.round(value));

// A new block goes in the upper middle of what's on screen, each one a step
// apart from the one added before, so they don't land on top of each other
function next_spot() {
    const rect = board_el.value.getBoundingClientRect();
    const middle = screenToFlowCoordinate({ x: rect.left + rect.width / 2, y: rect.top + rect.height / 3 });
    const step = (added++ % 6) * GRID;

    return { x: to_grid(middle.x - 140 + step), y: to_grid(middle.y - 60 + step) };
}

function add_block(type, data = {}) {
    addNodes(
        layered({
            id: block_id(type),
            type,
            position: next_spot(),
            data: { ...block_defaults[type](), ...data },
        }),
    );
}

// Copies the picked blocks and the wires between them. Text picked on the page
// is copied as text instead.
function copy_picked() {
    const picked = nodes.value.filter((block) => block.selected);

    if (!picked.length || window.getSelection()?.toString()) {
        return false;
    }

    const count = copy_blocks(picked, edges.value);

    $q.notify({ message: `${count} block${count === 1 ? '' : 's'} copied.`, icon: 'sym_r_content_copy' });

    return true;
}

// Pastes what was copied where a new block goes, picked, to move it together
function paste_copied() {
    const pasted = pasted_blocks({
        at: next_spot(),
        devices: devices.value,
        // A scene doesn't set itself
        scenes: store.getters['automations/scenes_in_home'](props.automation.home_uuid)
            .map((scene) => scene.uuid)
            .filter((uuid) => uuid !== props.automation.uuid),
        left_out_types: is_scene ? TRIGGERS : [],
    });

    if (!pasted) {
        return false;
    }

    if (pasted.blocks.length) {
        removeSelectedElements();
        addNodes(pasted.blocks.map((block) => layered({ ...block, selected: true })));
        addEdges(pasted.wires.map((wire) => ({ ...wire, type: 'wire' })));
    }

    if (pasted.left_out) {
        const blocks = `${pasted.left_out} block${pasted.left_out === 1 ? '' : 's'}`;

        $q.notify({ message: `${blocks} left out: ${pasted.left_out === 1 ? 'it can’t' : 'they can’t'} go on this board.` });
    }

    return true;
}

// Ctrl (⌘ on a Mac) with Z undoes, with Y or Shift+Z redoes, with C copies the
// picked blocks and with V pastes them. Not while typing: there they work on the text.
const MOD = isMacOs() ? '⌘' : 'Ctrl+';

function on_key(event) {
    const typing = event.target.closest?.('input, textarea, select, [contenteditable="true"]');

    if (!props.editable || typing || event.altKey || !(isMacOs() ? event.metaKey : event.ctrlKey)) {
        return;
    }

    const key = event.key.toLowerCase();
    let handled = true;

    if (key === 'z' && !event.shiftKey) {
        undo();
    } else if (key === 'y' || (key === 'z' && event.shiftKey)) {
        redo();
    } else if (key === 'c') {
        handled = copy_picked();
    } else if (key === 'v') {
        handled = paste_copied();
    } else {
        handled = false;
    }

    if (handled) {
        event.preventDefault();
    }
}

onMounted(() => window.addEventListener('keydown', on_key));
onBeforeUnmount(() => window.removeEventListener('keydown', on_key));

// Room around the blocks a group outlines, and above them for its title and description
const GROUP_PADDING = GRID;
const GROUP_HEADER = GRID * 4;

// A new group outlines the picked blocks, or else is an empty one in the middle
function add_group() {
    const picked = nodes.value.filter((block) => block.selected);

    if (!picked.length) {
        add_block('group');
        return;
    }

    const left = grid_down(Math.min(...picked.map((block) => block.position.x)) - GROUP_PADDING);
    const top = grid_down(Math.min(...picked.map((block) => block.position.y)) - GROUP_PADDING - GROUP_HEADER);
    const right = grid_up(Math.max(...picked.map((block) => block.position.x + block.dimensions.width)) + GROUP_PADDING);
    const bottom = grid_up(Math.max(...picked.map((block) => block.position.y + block.dimensions.height)) + GROUP_PADDING);

    addNodes(
        layered({
            id: block_id('group'),
            type: 'group',
            position: { x: left, y: top },
            data: { ...block_defaults.group(), width: right - left, height: bottom - top },
        }),
    );
}
</script>

<template>
    <div class="automation-editor" :class="{ 'automation-editor--full': full_screen }">
        <div class="automation-toolbar">
            <q-btn
                flat
                round
                icon="sym_r_arrow_back"
                aria-label="Back to automations"
                v-bind="link_to(route('automations.index'))"
            />

            <q-input
                v-model="name"
                class="automation-toolbar__name"
                borderless
                dense
                maxlength="255"
                :aria-label="is_scene ? 'Scene name' : 'Automation name'"
                :readonly="!editable"
            />

            <div class="automation-toolbar__status" :class="{ 'text-negative': status === 'failed' }">
                {{ status_text }}
                <q-btn v-if="status === 'failed'" flat dense no-caps color="primary" label="Try again" @click="save" />
            </div>

            <q-btn
                v-if="is_scene && is_at_work(automation)"
                unelevated
                rounded
                no-caps
                class="btn-tonal"
                icon="sym_r_stop"
                label="Stop"
                :loading="stopping === automation.uuid"
                @click="stop(automation)"
            >
                <q-tooltip>Stop its Sleeps and Loops, and put its devices back as they were</q-tooltip>
            </q-btn>

            <q-btn
                unelevated
                rounded
                no-caps
                class="btn-tonal"
                :icon="is_scene ? 'sym_r_auto_awesome' : 'sym_r_play_arrow'"
                :label="is_scene ? 'Set now' : 'Run now'"
                :disable="!is_enabled || status !== 'saved'"
                :loading="running"
                @click="run_now"
            >
                <q-tooltip>{{ run_now_hint }}</q-tooltip>
            </q-btn>

            <div v-if="!is_scene" class="automation-toolbar__switch">
                <span>{{ is_enabled ? 'On' : 'Off' }}</span>
                <MdSwitch v-model="is_enabled" label="Automation on" :disabled="!editable" />
            </div>
        </div>

        <!-- What can be added to the board, then the board's own buttons -->
        <div class="automation-toolbar">
            <template v-if="editable">
                <q-btn unelevated rounded no-caps class="btn-tonal" icon="sym_r_add" label="Device">
                    <q-menu anchor="bottom left" self="top left" class="automation-board__menu">
                        <q-list>
                            <template v-for="section in device_sections" :key="section.key">
                                <q-item-label v-if="section.name" header class="automation-board__room">
                                    {{ section.name }}
                                </q-item-label>
                                <q-item
                                    v-for="device in section.devices"
                                    :key="device.uuid"
                                    v-close-popup
                                    clickable
                                    @click="add_block('device', { device: device.uuid })"
                                >
                                    <q-item-section avatar>
                                        <q-icon :name="icon_of(device)" />
                                    </q-item-section>
                                    <q-item-section>{{ device.name }}</q-item-section>
                                </q-item>
                            </template>
                            <q-item v-if="!devices.length">
                                <q-item-section class="text-muted">This home has no devices yet.</q-item-section>
                            </q-item>
                        </q-list>
                    </q-menu>
                </q-btn>
                <q-btn
                    v-for="menu in menus"
                    :key="menu.label"
                    unelevated
                    rounded
                    no-caps
                    class="btn-tonal"
                    :icon="menu.icon"
                    :label="menu.label"
                >
                    <q-menu anchor="bottom left" self="top left">
                        <q-list>
                            <q-item v-for="block in menu.blocks" :key="block.type" v-close-popup clickable @click="add_block(block.type)">
                                <q-item-section avatar>
                                    <q-icon :name="block.icon" />
                                </q-item-section>
                                <q-item-section>
                                    <q-item-label>{{ block.label }}</q-item-label>
                                    <q-item-label caption>{{ block.caption }}</q-item-label>
                                </q-item-section>
                            </q-item>
                        </q-list>
                    </q-menu>
                </q-btn>
                <q-btn unelevated rounded no-caps class="btn-tonal" icon="sym_r_bolt" label="Set State" @click="add_block('set_state')" />
                <q-btn unelevated rounded no-caps class="btn-tonal" icon="sym_r_exposure" label="Adjust" @click="add_block('adjust')">
                    <q-tooltip>Raise or lower a number, like a brightness, or toggle on and off</q-tooltip>
                </q-btn>
                <q-btn unelevated rounded no-caps class="btn-tonal" icon="sym_r_auto_awesome" label="Scene" @click="add_block('scene')">
                    <q-tooltip>Set one of the home's scenes</q-tooltip>
                </q-btn>
                <q-btn unelevated rounded no-caps class="btn-tonal" icon="sym_r_crop_free" label="Group" @click="add_group">
                    <q-tooltip>Outline the picked blocks with a title and a description</q-tooltip>
                </q-btn>
            </template>

            <q-space />

            <template v-if="editable">
                <q-btn flat round icon="sym_r_undo" aria-label="Undo" :disable="!can_undo" @click="undo">
                    <q-tooltip>Undo ({{ MOD }}Z)</q-tooltip>
                </q-btn>
                <q-btn flat round icon="sym_r_redo" aria-label="Redo" :disable="!can_redo" @click="redo">
                    <q-tooltip>Redo ({{ MOD }}{{ MOD === '⌘' ? '⇧Z' : 'Y' }})</q-tooltip>
                </q-btn>
            </template>

            <q-btn
                flat
                round
                icon="sym_r_history"
                :aria-pressed="history_open"
                aria-label="Run history"
                :class="{ 'automation-toolbar__picked': history_open }"
                @click="history_open = !history_open"
            >
                <q-tooltip>Run history</q-tooltip>
            </q-btn>

            <q-btn
                flat
                round
                :icon="snap ? 'sym_r_grid_on' : 'sym_r_grid_off'"
                :aria-pressed="snap"
                aria-label="Snap blocks to the grid"
                :disable="!editable"
                @click="snap = !snap"
            >
                <q-tooltip>{{ snap ? 'Blocks snap to the grid' : 'Blocks move freely' }}</q-tooltip>
            </q-btn>

            <q-btn
                flat
                round
                :icon="full_screen ? 'sym_r_fullscreen_exit' : 'sym_r_fullscreen'"
                :aria-label="full_screen ? 'Leave full screen' : 'Full screen'"
                @click="toggle_full_screen"
            >
                <q-tooltip>{{ full_screen ? 'Leave full screen' : 'Full screen' }}</q-tooltip>
            </q-btn>
        </div>

        <div ref="board_el" class="automation-board">
            <VueFlow
                :nodes="start_blocks"
                :edges="start_wires"
                :node-types="node_types"
                :edge-types="edge_types"
                :default-viewport="start_view"
                :min-zoom="0.2"
                :max-zoom="2"
                :snap-to-grid="snap"
                :snap-grid="[GRID, GRID]"
                :is-valid-connection="can_wire"
                :nodes-draggable="editable"
                :nodes-connectable="editable"
                :elements-selectable="editable"
                :delete-key-code="editable ? ['Backspace', 'Delete'] : null"
                :zoom-on-double-click="false"
            >
                <Background :gap="GRID" :size="1.6" />

                <Panel position="bottom-right" class="automation-board__zoom">
                    <q-btn flat round icon="sym_r_remove" aria-label="Zoom out" @click="zoomOut()" />
                    <q-btn flat round icon="sym_r_fit_screen" aria-label="Show every block" @click="fitView({ padding: 0.2 })" />
                    <q-btn flat round icon="sym_r_add" aria-label="Zoom in" @click="zoomIn()" />
                </Panel>
            </VueFlow>

            <RunHistory
                v-if="history_open"
                :automation="automation"
                :ran="runs_seen"
                @show="light_up"
                @close="history_open = false"
            />

            <div v-if="!nodes.length" class="automation-board__empty">
                <q-icon name="sym_r_account_tree" size="40px" />
                <div class="md-title q-mt-md">An empty board</div>
                <div class="text-body1 text-muted q-mt-sm">
                    <template v-if="editable && is_scene">
                        Add a Set State and pick its devices and their states: it sets them each time the scene is set.
                        Wire a condition into it to set them only while the condition holds.
                    </template>
                    <template v-else-if="editable">
                        Add a device, a condition and a Set State, then wire the device's state into the condition and the
                        condition into the Set State.
                    </template>
                    <template v-else>Nothing has been added to this {{ is_scene ? 'scene' : 'automation' }} yet.</template>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* Fills the page's card: the toolbars, then the board in all the room left */
.automation-editor {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-height: 0;
}

.automation-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 8px;
}

.automation-toolbar__name {
    flex: 1;
    min-width: 160px;
}

.automation-toolbar__name :deep(input) {
    font-size: 22px;
    font-weight: 500;
}

.automation-toolbar__status {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 13px;
    color: var(--md-on-surface-variant);
}

.automation-toolbar__picked {
    background: var(--md-secondary-container);
    color: var(--md-on-secondary-container);
}

.automation-toolbar__switch {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-left: 8px;
    font-size: 14px;
    font-weight: 500;
}

/* Vue Flow fills it whole (see below) */
.automation-board {
    position: relative;
    flex: 1;
    min-height: 360px;
    border-radius: 18px;
    background: var(--md-surface-container-low);
    overflow: hidden;
}

/* Full screen: over the app's header and navigation, clear of a phone's notch */
.automation-editor--full {
    position: fixed;
    inset: 0;
    z-index: 4000;
    gap: 8px;
    padding: max(8px, env(safe-area-inset-top)) max(16px, env(safe-area-inset-right))
        max(16px, env(safe-area-inset-bottom)) max(16px, env(safe-area-inset-left));
    background: var(--md-surface);
}

.automation-editor--full .automation-board {
    min-height: 0;
}

.automation-board__zoom {
    display: flex;
    gap: 2px;
    padding: 4px;
    border-radius: 24px;
    background: var(--md-surface);
    box-shadow: 0 1px 3px rgb(0 0 0 / 0.12);
}

.automation-board__empty {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 24px;
    color: var(--md-on-surface);
    text-align: center;
    pointer-events: none;
}

.automation-board__empty .text-body1 {
    max-width: 420px;
}
</style>

<style>
/* The board's height comes from the page, which Vue Flow's 100% can't follow */
.automation-board > .vue-flow {
    position: absolute;
    inset: 0;
}

/* Vue Flow's parts, in the app's colours, light and dark */
.automation-board .vue-flow__background circle {
    fill: var(--md-outline-variant);
}

.automation-board .vue-flow__node {
    border-radius: 24px;
}

/* A group lets the pointer through, but for its header and edges. Vue Flow
   sets the node's pointer-events itself, so this needs !important. */
.automation-board .vue-flow__node-group {
    pointer-events: none !important;
}

/* Round, on the block's edge (Vue Flow centres them there) */
.automation-board .vue-flow__handle {
    width: 14px;
    height: 14px;
    border: 3px solid var(--md-surface);
    border-radius: 50%;
    background: var(--tone-solid, var(--md-outline));
}

.automation-board .vue-flow__handle.connectingto,
.automation-board .vue-flow__handle.valid {
    box-shadow: 0 0 0 4px color-mix(in srgb, var(--md-primary) 35%, transparent);
}

.automation-board .vue-flow__edge-path,
.automation-board .vue-flow__connection-path {
    stroke: var(--md-outline);
    stroke-width: 2.5;
}

.automation-board .vue-flow__edge.selected .vue-flow__edge-path {
    stroke: var(--md-primary);
    stroke-width: 3.5;
}

/* A wire the automation just went along: dashes flowing to the block it goes into */
.automation-board .vue-flow__edge-path.board-wire--lit {
    stroke: var(--md-primary);
    stroke-width: 3.5;
    stroke-dasharray: 8 6;
    animation: board-wire-flow 0.5s linear infinite;
}

@keyframes board-wire-flow {
    to {
        stroke-dashoffset: -14;
    }
}

@media (prefers-reduced-motion: reduce) {
    .automation-board .vue-flow__edge-path.board-wire--lit {
        animation: none;
    }
}

.automation-board .vue-flow__selection,
.automation-board .vue-flow__nodesselection-rect {
    border: 1px solid var(--md-primary);
    background: color-mix(in srgb, var(--md-primary) 8%, transparent);
}

.automation-board__menu {
    max-height: 360px;
}

/* A room's name over its devices in the Device menu */
.automation-board__room {
    padding: 12px 16px 4px;
    font-size: 12px;
    font-weight: 500;
    letter-spacing: 0.4px;
    color: var(--md-on-surface-variant);
}
</style>
