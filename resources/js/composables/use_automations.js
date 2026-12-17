import { computed, watch } from 'vue';
import { useVueFlow } from '@vue-flow/core';
import { useStore } from 'vuex';
import { int_to_hex, mode_options } from '@/composables/use_devices';

// What the blocks of an automation's board show and compare. A state that is
// a number (brightness, temperature) compares with =, ≠, >, <, ≥ and ≤. One
// that is on or off, a choice (an effect) or a colour only with = and ≠.
// What the blocks do once the board runs is told in AutomationRun on the server.

export const OPERATORS = [
    { value: '=', label: '=' },
    { value: '!=', label: '≠' },
    { value: '>', label: '>' },
    { value: '<', label: '<' },
    { value: '>=', label: '≥' },
    { value: '<=', label: '≤' },
];

// The size of the board's grid, which blocks snap to
export const GRID = 24;

// What an Every or a Sleep block counts in
export const UNITS = [
    { value: 'seconds', label: 'seconds' },
    { value: 'minutes', label: 'minutes' },
    { value: 'hours', label: 'hours' },
];

// The blocks of which one output is on: Then or Else, a Switch's case or Default, a NOT's
export const DECIDING = ['condition', 'switch', 'and', 'or', 'not'];

// The blocks that compare a state: the one wired into them, or else the one the
// block before them compares, passed along
export const COMPARING = ['condition', 'switch', 'loop'];

// The blocks that fire on their own, or once they've done something. What they
// fire into checks right then.
export const FIRING = ['every', 'sleep', 'set_state', 'adjust', 'loop'];

// The blocks that do something each time an output wired into them turns on, or a block fires into them
const DOING = ['set_state', 'adjust', 'sleep'];

// How long an Every or a Sleep block counts, e.g. "5 minutes", "1 hour"
export const duration_text = ({ amount, unit }) => `${amount} ${amount === 1 ? unit.slice(0, -1) : unit}`;

export const is_number = (ability) => ['slider', 'reading'].includes(ability?.control.type);

export const operators_for = (ability) => (is_number(ability) ? OPERATORS : OPERATORS.slice(0, 2));

// Whether a comparison { operator, value } holds for a state's value, as the
// server checks it: not while either is unknown
export function compares({ operator, value }, now) {
    if (now === null || now === undefined || value === null || value === undefined) {
        return false;
    }

    switch (operator) {
        case '=':
            return now === value;
        case '!=':
            return now !== value;
        case '>':
            return now > value;
        case '<':
            return now < value;
        case '>=':
            return now >= value;
        case '<=':
            return now <= value;
        default:
            return false;
    }
}

// What an Adjust block changes: a number that's set, not only read (a brightness),
// which it raises or lowers, or an on and off, which it toggles
export const is_adjustable = (ability) => ['slider', 'toggle'].includes(ability.control.type);

// The kind of value a state holds, as a Device block names it
export function value_type(ability) {
    switch (ability.control.type) {
        case 'toggle':
            return 'bool';
        case 'color':
            return 'color';
        case 'mode':
            return 'choice';
        default:
            return ability.type === 'float' ? 'float' : 'int';
    }
}

// A state's value as people read it, e.g. "On", "70%", "Rainbow"
export function value_text(device, ability, value) {
    if (value === undefined || value === null) {
        return '—';
    }

    switch (ability.control.type) {
        case 'toggle':
            return value ? 'On' : 'Off';
        case 'color':
            return int_to_hex(value).toUpperCase();
        case 'mode':
            return mode_options(device, ability).find((option) => option.value === value)?.label ?? String(value);
        default:
            return `${value}${ability.control.unit ?? ''}`;
    }
}

// What a Set State block sets a state to when it's added: what the device
// has now, or else on, full, white or the first setting
export function starting_value(device, ability) {
    const value = device.state[ability.field];

    if (value !== undefined && value !== null) {
        return value;
    }

    switch (ability.control.type) {
        case 'toggle':
            return true;
        case 'color':
            return 0xffffff;
        case 'mode':
            return mode_options(device, ability)[0]?.value ?? null;
        default:
            return ability.max ?? 100;
    }
}

// A new block's settings, by its type
export const block_defaults = {
    device: () => ({ device: null }),
    condition: () => ({ operator: '=', value: null }),
    switch: () => ({ cases: [new_case()] }),
    and: () => ({}),
    or: () => ({}),
    not: () => ({}),
    set_state: () => ({ devices: [], state: {} }),
    // By how much each number changes, e.g. { brightness: -10 }, and the on and offs it toggles
    adjust: () => ({ devices: [], by: {}, toggle: [] }),
    every: () => ({ amount: 5, unit: 'minutes' }),
    sleep: () => ({ amount: 30, unit: 'seconds' }),
    loop: () => ({ until: true, operator: '=', value: null, amount: 1, unit: 'minutes' }),
    // A size on the grid
    group: () => ({ title: '', description: '', width: GRID * 20, height: GRID * 13 }),
};

// Unique on the board, also without a secure context for crypto.randomUUID()
export const block_id = (type) => `${type}-${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`;

// A Switch's new case. Its id names its output.
export const new_case = () => ({ id: block_id('case'), operator: '=', value: null });

// What can be wired into what, never back into the same block:
// - a device's state into a block that compares it, or into a NOT (its on or off)
// - a deciding block's output on into another, into a Loop (which counts only
//   while it's on), a Set State, an Adjust or a Sleep
// - what fires into the blocks that check right then, a Set State, an Adjust or a Sleep
export function can_wire(connection, { sourceNode, targetNode }) {
    const target = targetNode.type;

    if (sourceNode.id === targetNode.id) {
        return false;
    }

    if (sourceNode.type === 'device') {
        return [...COMPARING, 'not'].includes(target);
    }

    if (DECIDING.includes(sourceNode.type)) {
        return [...COMPARING, 'and', 'or', 'not', ...DOING].includes(target);
    }

    return FIRING.includes(sourceNode.type) && [...COMPARING, 'and', 'or', ...DOING].includes(target);
}

// The device state a Condition, a Switch or a Loop compares: the one wired into
// it, or else the one the block before it compares, passed along.
// { device: uuid, field, passed: whether it comes from the block before }
export function compared_state(id, { findNode, edges }, seen = new Set()) {
    if (seen.has(id)) {
        return null;
    }

    seen.add(id);

    const inputs = edges.filter((edge) => edge.target === id);
    const own = inputs.find((edge) => findNode(edge.source)?.type === 'device');

    if (own) {
        return { device: findNode(own.source).data.device, field: own.sourceHandle, passed: seen.size > 1 };
    }

    for (const input of inputs) {
        const state = COMPARING.includes(findNode(input.source)?.type) && compared_state(input.source, { findNode, edges }, seen);

        if (state) {
            return state;
        }
    }

    return null;
}

// Whether a block acts only when fired into: a block that fires is wired into
// it, or it compares and is wired after such a block
export function acts_when_fired(id, { findNode, edges }, seen = new Set()) {
    if (seen.has(id)) {
        return false;
    }

    seen.add(id);

    const compares = COMPARING.includes(findNode(id)?.type);

    return edges.some((edge) => {
        const source = findNode(edge.source)?.type;

        return (
            edge.target === id &&
            (FIRING.includes(source) || (compares && DECIDING.includes(source) && acts_when_fired(edge.source, { findNode, edges }, seen)))
        );
    });
}

// For a block that compares a state: the device and the ability of the state
// it compares, whether it's passed along from the block before, and whether
// the block acts only when fired into
export function use_compared_state(id) {
    const store = useStore();
    const { findNode, edges } = useVueFlow();

    const state = computed(() => compared_state(id, { findNode, edges: edges.value }));
    const device = computed(() => (state.value ? store.getters['devices/find'](state.value.device) : null));
    const ability = computed(() => {
        const ability = device.value && store.state.catalog.abilities[state.value.field];

        return ability ? { field: state.value.field, ...ability } : null;
    });
    const is_passed = computed(() => Boolean(state.value?.passed));
    const fired_only = computed(() => acts_when_fired(id, { findNode, edges: edges.value }));

    return { device, ability, is_passed, fired_only };
}

// A comparison { operator, value } once it compares another state: its value
// starts over, and so does an operator the new state can't use
export const restarted = ({ operator }, ability) => ({
    operator: operators_for(ability).some((usable) => usable.value === operator) ? operator : '=',
    value: null,
});

// Calls restart() each time a block comes to compare another state than before.
// Not when it gets its first one, nor when it's unwired and wired back the same.
export function on_new_state(ability, restart) {
    let last_field = ability.value?.field ?? null;

    watch(
        () => ability.value?.field ?? null,
        (now) => {
            if (now && last_field && now !== last_field) {
                restart();
            }

            if (now) {
                last_field = now;
            }
        },
    );
}
