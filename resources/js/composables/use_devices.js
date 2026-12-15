import { ref, watch } from 'vue';
import axios from 'axios';
import { Notify } from 'quasar';
import { time_ago } from '@/composables/use_time';

// Everything a device can do comes from its abilities. Each ability names a
// control type (toggle, slider, color, mode) in config/device.php, and the UI
// only ever looks at those control types — never at the device type.

// Rooms take turns through the colour families, keyed by id so a room keeps its colour
const room_tones = ['cyan', 'violet', 'rose', 'green', 'orange', 'blue', 'amber'];

export const room_tone = (room_id) => (room_id ? room_tones[room_id % room_tones.length] : 'cyan');

export const int_to_hex = (value) => `#${Number(value ?? 0).toString(16).padStart(6, '0')}`;
export const hex_to_int = (hex) => parseInt(hex.replace('#', ''), 16);

// The device's abilities with how each one is controlled, in config order
export function device_controls(device, abilities) {
    return device.abilities
        .map((field) => ({ field, ...abilities[field] }))
        .filter((ability) => ability.control);
}

export function find_control(device, abilities, type) {
    return device_controls(device, abilities).find((ability) => ability.control.type === type) ?? null;
}

export function can_control(device) {
    return device.is_online && !device.is_passive;
}

// The settings a mode control can pick: those the device's board supports, or
// all of them until it has said which
export function mode_options(device, ability) {
    const supported = device.modes?.[ability.field];

    return (ability.options ?? []).filter((option) => !supported || supported.includes(option.value));
}

// null when the device can't be switched on and off
export function is_on(device, abilities) {
    const toggle = find_control(device, abilities, 'toggle');

    return toggle ? Boolean(device.state[toggle.field]) : null;
}

// Highlighted on screen: switched on, or a dimmer-only device above its minimum
export function is_active(device, abilities) {
    const on = is_on(device, abilities);

    if (on !== null) {
        return on;
    }

    const slider = find_control(device, abilities, 'slider');

    return slider ? Number(device.state[slider.field] ?? 0) > (slider.min ?? 0) : false;
}

// What the device measures and has reported, e.g. its temperature and humidity
export function device_readings(device, abilities) {
    return device_controls(device, abilities)
        .filter((ability) => ability.control.type === 'reading' && device.state[ability.field] !== undefined)
        .map((ability) => ({ ...ability, value: device.state[ability.field] }));
}

// A reading with its unit, e.g. "25°C"
export const reading_text = (reading) => `${reading.value}${reading.control.unit ?? ''}`;

// When an offline board was last heard from
export function last_seen_text(board) {
    return board.last_active ? `Last seen ${time_ago(board.last_active)}` : "Hasn't connected yet";
}

export function status_text(device, abilities) {
    if (!device.is_online) {
        return 'Offline';
    }

    const on = is_on(device, abilities);

    if (on === false) {
        return 'Off';
    }

    const slider = find_control(device, abilities, 'slider');

    if (slider && device.state[slider.field] !== undefined) {
        return `${device.state[slider.field]}${slider.control.unit ?? ''}`;
    }

    // A sensor shows what it measures, e.g. "25°C · 50%"
    const readings = device_readings(device, abilities);

    if (readings.length) {
        return readings.map(reading_text).join(' · ');
    }

    return on ? 'On' : '';
}

// The colour a light is set to. null for white light, which keeps the warm
// colour family of its type and stays visible on light backgrounds.
export function light_color(device, abilities) {
    const color = find_control(device, abilities, 'color');

    if (!color || device.state[color.field] === undefined) {
        return null;
    }

    const value = Number(device.state[color.field]);
    const is_near_white = [16, 8, 0].every((shift) => ((value >> shift) & 0xff) > 220);

    return is_near_white ? null : int_to_hex(value);
}

// The soft colour families a device can be shown in: the tone-* classes of
// app.scss, as listed in config('device.tones')
export const TONES = ['amber', 'orange', 'rose', 'violet', 'blue', 'cyan', 'green', 'slate'];

// A device's colour family: the one picked for it, or its type's
export const tone_of = (device, device_type) => device.tone ?? device_type?.tone ?? 'cyan';

// CSS variables that tint a device's tile and controls in its light colour,
// on top of its tone-* class
export function tone_style(device, abilities) {
    const color = light_color(device, abilities);

    if (!color) {
        return {};
    }

    const value = hex_to_int(color);
    const luminance = (0.299 * ((value >> 16) & 0xff) + 0.587 * ((value >> 8) & 0xff) + 0.114 * (value & 0xff)) / 255;

    return {
        '--tone-solid': color,
        '--tone-on-solid': luminance > 0.6 ? '#1b1b1b' : '#ffffff',
        '--tone-container': `color-mix(in srgb, ${color} 30%, var(--md-tile))`,
        '--tone-on-container': 'var(--md-on-surface)',
    };
}

// What to send when a slider is released. Like a dimmer: moving it switches
// the device on, and dragging it all the way down switches it off.
export function slider_changes(device, abilities, slider, value) {
    const toggle = find_control(device, abilities, 'toggle');

    if (!toggle) {
        return { [slider.field]: value };
    }

    if (value <= (slider.min ?? 0)) {
        return { [toggle.field]: false };
    }

    return { [slider.field]: value, ...(is_on(device, abilities) ? {} : { [toggle.field]: true }) };
}

// Keeps a local copy of the devices so controls respond instantly, sends the
// change in the background and rolls it back if the device can't be reached.
export function use_device_control(source) {
    const devices = ref([]);

    // Changes still on their way to the board, so a refresh doesn't undo them on screen
    const pending = new Map();

    watch(
        source,
        (fresh) => {
            devices.value = fresh.map((device) => ({
                ...device,
                state: { ...device.state, ...pending.get(device.uuid)?.state },
            }));
        },
        { immediate: true },
    );

    const find = (uuid) => devices.value.find((device) => device.uuid === uuid);

    // Shows { uuid: changes } at once and sends it with send(), which resolves to
    // { uuid: state } as the server saved it
    const apply = async (changes_by_uuid, send) => {
        const sent = Object.entries(changes_by_uuid).flatMap(([uuid, changes]) => {
            const device = find(uuid);

            if (!device) {
                return [];
            }

            const previous = { ...device.state };
            const entry = pending.get(uuid) ?? { state: {}, request: 0 };
            const request = ++entry.request;

            Object.assign(entry.state, changes);
            pending.set(uuid, entry);
            device.state = { ...device.state, ...changes };

            // Only the newest request of a device decides what ends up on screen
            return [{ uuid, name: device.name, previous, is_latest: () => request === entry.request }];
        });

        if (!sent.length) {
            return;
        }

        try {
            const states = await send();

            for (const { uuid, is_latest } of sent) {
                if (is_latest() && find(uuid) && states[uuid]) {
                    find(uuid).state = states[uuid];
                }
            }
        } catch (error) {
            for (const { uuid, previous, is_latest } of sent) {
                if (is_latest() && find(uuid)) {
                    find(uuid).state = previous;
                }
            }

            Notify.create({
                type: 'negative',
                message: error.response?.data?.message ?? `Couldn't update ${sent.map(({ name }) => name).join(', ')}.`,
            });
        } finally {
            for (const { uuid, is_latest } of sent) {
                if (is_latest()) {
                    pending.delete(uuid);
                }
            }
        }
    };

    const set_state = (uuid, changes) =>
        apply({ [uuid]: changes }, async () => {
            const { data } = await axios.patch(route('devices.state', uuid), { state: changes });

            return { [uuid]: data.device.state };
        });

    // Several devices in one request: each board gets one message for all of
    // its devices, so they switch together
    const set_states = (changes_by_uuid) =>
        apply(changes_by_uuid, async () => {
            const { data } = await axios.patch(route('devices.states'), { devices: changes_by_uuid });

            return Object.fromEntries(data.devices.map((device) => [device.uuid, device.state]));
        });

    return { devices, set_state, set_states };
}
