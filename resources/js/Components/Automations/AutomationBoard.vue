<script setup>
// An automation's board, as it was left: blocks to add, move, wire together
// and remove, on a grid they can snap to. A moment after the last change the
// whole board is saved: its name and whether it's on, the blocks with their
// settings and places, the wires, where it was scrolled and zoomed to, and the
// grid snap. Only the home's owners change it, the others in the home see it.
import { computed, markRaw, onBeforeUnmount, provide, ref, toRef, watch } from 'vue';
import { Panel, VueFlow, useVueFlow } from '@vue-flow/core';
import { Background } from '@vue-flow/background';
import { useStore } from 'vuex';
import '@vue-flow/core/dist/style.css';
import BoardWire from '@/Components/Automations/BoardWire.vue';
import ConditionBlock from '@/Components/Automations/ConditionBlock.vue';
import DeviceBlock from '@/Components/Automations/DeviceBlock.vue';
import SetStateBlock from '@/Components/Automations/SetStateBlock.vue';
import MdSwitch from '@/Components/MdSwitch.vue';
import { GRID, block_defaults, block_id, can_wire } from '@/composables/use_automations';
import { link_to } from '@/composables/use_link';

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

const store = useStore();

provide('editable', toRef(props, 'editable'));
provide(
    'home_uuid',
    computed(() => props.automation.home_uuid),
);

const node_types = {
    device: markRaw(DeviceBlock),
    condition: markRaw(ConditionBlock),
    set_state: markRaw(SetStateBlock),
};
const edge_types = { wire: markRaw(BoardWire) };

const {
    nodes,
    edges,
    viewport,
    addNodes,
    addEdges,
    removeEdges,
    findNode,
    getHandleConnections,
    screenToFlowCoordinate,
    zoomIn,
    zoomOut,
    fitView,
    onConnect,
} = useVueFlow();

// The board as it's saved, as text, so two boards compare at a glance
const serialize = ({ blocks, wires, view, name, is_enabled, snap }) =>
    JSON.stringify({
        name,
        is_enabled,
        blocks: blocks.map(({ id, type, position, data }) => ({
            id,
            type,
            position: { x: Math.round(position.x), y: Math.round(position.y) },
            data,
        })),
        wires: wires.map(({ id, source, sourceHandle, target, targetHandle }) => ({
            id,
            source,
            sourceHandle: sourceHandle ?? null,
            target,
            targetHandle: targetHandle ?? null,
        })),
        viewport: { x: Math.round(view.x), y: Math.round(view.y), zoom: Math.round(view.zoom * 1000) / 1000 },
        snap,
    });

// The board's own copies, as it changes them in place
const copy = (value) => JSON.parse(JSON.stringify(value));

const start_blocks = copy(props.automation.blocks);
const start_wires = copy(props.automation.wires).map((wire) => ({ ...wire, type: 'wire' }));
const start_view = props.automation.viewport ?? { x: 0, y: 0, zoom: 1 };

const name = ref(props.automation.name);
const is_enabled = ref(props.automation.is_enabled);
const snap = ref(props.automation.snap);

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

// A condition compares one state: a new wire into it takes the old one's place
onConnect((connection) => {
    if (findNode(connection.target)?.type === 'condition') {
        removeEdges(
            getHandleConnections({ nodeId: connection.target, type: 'target', id: 'in' }).map(({ edgeId }) => edgeId),
        );
    }

    addEdges({
        ...connection,
        id: `${connection.source}.${connection.sourceHandle}-${connection.target}`,
        type: 'wire',
    });
});

// The home's devices, to add to the board
const devices = computed(() => store.getters['devices/in_home'](props.automation.home_uuid));
const icon_of = (device) => store.getters['catalog/type_of'](device).icon;

const board_el = ref(null);
let added = 0;

const to_grid = (value) => (snap.value ? Math.round(value / GRID) * GRID : value);

// A new block goes in the upper middle of what's on screen, each one a step
// apart from the one added before, so they don't land on top of each other
function add_block(type, data = {}) {
    const rect = board_el.value.getBoundingClientRect();
    const middle = screenToFlowCoordinate({ x: rect.left + rect.width / 2, y: rect.top + rect.height / 3 });
    const step = (added++ % 6) * GRID;

    addNodes({
        id: block_id(type),
        type,
        position: { x: to_grid(middle.x - 140 + step), y: to_grid(middle.y - 60 + step) },
        data: { ...block_defaults[type](), ...data },
    });
}
</script>

<template>
    <div class="automation-editor">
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
                aria-label="Automation name"
                :readonly="!editable"
            />

            <div class="automation-toolbar__status" :class="{ 'text-negative': status === 'failed' }">
                {{ status_text }}
                <q-btn v-if="status === 'failed'" flat dense no-caps color="primary" label="Try again" @click="save" />
            </div>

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

            <div class="automation-toolbar__switch">
                <span>{{ is_enabled ? 'On' : 'Off' }}</span>
                <MdSwitch v-model="is_enabled" label="Automation on" :disabled="!editable" />
            </div>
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

                <Panel v-if="editable" position="top-left" class="automation-board__add">
                    <q-btn unelevated rounded no-caps class="btn-tonal" icon="sym_r_add" label="Device">
                        <q-menu anchor="bottom left" self="top left" class="automation-board__menu">
                            <q-list>
                                <q-item
                                    v-for="device in devices"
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
                                <q-item v-if="!devices.length">
                                    <q-item-section class="text-muted">This home has no devices yet.</q-item-section>
                                </q-item>
                            </q-list>
                        </q-menu>
                    </q-btn>
                    <q-btn unelevated rounded no-caps class="btn-tonal" icon="sym_r_rule" label="Condition" @click="add_block('condition')" />
                    <q-btn unelevated rounded no-caps class="btn-tonal" icon="sym_r_bolt" label="Set State" @click="add_block('set_state')" />
                </Panel>

                <Panel position="bottom-right" class="automation-board__zoom">
                    <q-btn flat round icon="sym_r_remove" aria-label="Zoom out" @click="zoomOut()" />
                    <q-btn flat round icon="sym_r_fit_screen" aria-label="Show every block" @click="fitView({ padding: 0.2 })" />
                    <q-btn flat round icon="sym_r_add" aria-label="Zoom in" @click="zoomIn()" />
                </Panel>
            </VueFlow>

            <div v-if="!nodes.length" class="automation-board__empty">
                <q-icon name="sym_r_account_tree" size="40px" />
                <div class="md-title q-mt-md">An empty board</div>
                <div class="text-body1 text-muted q-mt-sm">
                    <template v-if="editable">
                        Add a device, a condition and a Set State, then wire the device's state into the condition and the
                        condition into the Set State.
                    </template>
                    <template v-else>Nothing has been added to this automation yet.</template>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.automation-editor {
    display: flex;
    flex-direction: column;
    gap: 16px;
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

.automation-toolbar__switch {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-left: 8px;
    font-size: 14px;
    font-weight: 500;
}

/* The board fills the rest of the page's card */
.automation-board {
    position: relative;
    height: calc(100dvh - 232px);
    min-height: 420px;
    border-radius: 24px;
    background: var(--md-surface-container-low);
    overflow: hidden;
}

@media (max-width: 599.98px) {
    .automation-board {
        height: calc(100dvh - 300px);
        min-height: 360px;
        border-radius: 20px;
    }
}

.automation-board__add {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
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
/* Vue Flow's parts, in the app's colours, light and dark */
.automation-board .vue-flow__background circle {
    fill: var(--md-outline-variant);
}

.automation-board .vue-flow__node {
    border-radius: 24px;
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

.automation-board .vue-flow__selection,
.automation-board .vue-flow__nodesselection-rect {
    border: 1px solid var(--md-primary);
    background: color-mix(in srgb, var(--md-primary) 8%, transparent);
}

.automation-board__menu {
    max-height: 360px;
}
</style>
