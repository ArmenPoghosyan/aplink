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

// The blocks that are true or false. Wired into an AND or an OR, they tell it
// whether they are; the others fire into it, so it checks right then. Into a
// Condition, all but the device state it compares fire.
export const TRUTH_BLOCKS = ['condition', 'and', 'or'];

// How long an Every or a Sleep block counts, e.g. "5 minutes", "1 hour"
export const duration_text = ({ amount, unit }) => `${amount} ${amount === 1 ? unit.slice(0, -1) : unit}`;

export const is_number = (ability) => ['slider', 'reading'].includes(ability?.control.type);

export const operators_for = (ability) => (is_number(ability) ? OPERATORS : OPERATORS.slice(0, 2));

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
    and: () => ({}),
    or: () => ({}),
    set_state: () => ({ device: null, state: {} }),
    every: () => ({ amount: 5, unit: 'minutes' }),
    sleep: () => ({ amount: 30, unit: 'seconds' }),
    // A size on the grid
    group: () => ({ title: '', description: '', width: GRID * 20, height: GRID * 13 }),
};

// Unique on the board, also without a secure context for crypto.randomUUID()
export const block_id = (type) => `${type}-${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`;

// The blocks that fire out, and those that take what's fired into them
const FIRE_OUT = ['condition', 'and', 'or', 'every', 'set_state', 'sleep'];
const TAKE_IN = ['condition', 'and', 'or', 'set_state', 'sleep'];

// A device's state goes into a condition. What fires out goes into a
// condition (so "else if"), an AND, an OR, a Set State or a Sleep, but not
// back into the same block.
export const can_wire = (connection, { sourceNode, targetNode }) =>
    sourceNode.id !== targetNode.id &&
    ((sourceNode.type === 'device' && targetNode.type === 'condition') ||
        (FIRE_OUT.includes(sourceNode.type) && TAKE_IN.includes(targetNode.type)));
