import { time_ago } from '@/composables/use_time';

// Everything a device can do comes from its abilities. Each ability names a
// control type (toggle, slider, color, mode) in config/device.php, and the UI
// only ever looks at those control types — never at the device type.

// Each room gets a colour family from its uuid, so a room keeps its colour
const room_tones = ['cyan', 'violet', 'rose', 'green', 'orange', 'blue', 'amber'];

export const room_tone = (room_uuid) =>
    room_uuid ? room_tones[parseInt(room_uuid.slice(-8), 16) % room_tones.length] : 'cyan';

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

// The modes as they're shown: one that follows another (an effect's speed)
// right after it, and only while that one runs something (a solid light has no
// speed). A follower whose leader the device doesn't have is shown as usual.
export function shown_modes(device, modes) {
    const is_leader = (mode) => modes.some((other) => other.control.follows === mode.field);
    const has_leader = (mode) => modes.some((other) => other.field === mode.control.follows);

    // The leader is set to something other than its plain setting
    const leader_runs = (leader) => {
        const value = device.state[leader.field];

        return value !== undefined && value !== null && Number(value) !== leader.control.plain;
    };

    return modes
        .filter((mode) => !has_leader(mode))
        .flatMap((mode) =>
            is_leader(mode) && leader_runs(mode)
                ? [mode, ...modes.filter((other) => other.control.follows === mode.field)]
                : [mode],
        );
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

// The effect a light is running, e.g. { value: 21, label: 'Rainbow' }. null
// while it shows its colour as it is: its mode's plain setting.
export function running_effect(device, abilities) {
    const effect = device_controls(device, abilities).find((ability) => ability.control.plain !== undefined);
    const value = effect ? device.state[effect.field] : undefined;

    if (value === undefined || value === null || Number(value) === effect.control.plain) {
        return null;
    }

    const option = effect.options?.find((option) => option.value === Number(value));

    return option ?? { value: Number(value), label: effect.control.label };
}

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
