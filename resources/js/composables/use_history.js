// What a device's history and a home's activity show: each change of a
// device's state, when it was made and who made it (someone in the app,
// through Google Home or an assistant, an automation, a scene, or the device
// itself). Changes made together are one entry.
import { value_text } from '@/composables/use_devices';
import { day_text } from '@/composables/use_time';

// Who made a change, as an icon
export const VIA_ICONS = {
    app: 'sym_r_person',
    google: 'sym_r_home',
    assistant: 'sym_r_smart_toy',
    automation: 'sym_r_account_tree',
    device: 'sym_r_touch_app',
};

// The same moment, by the same one, on the same device
const made_together = (a, b) =>
    a.at === b.at &&
    a.via === b.via &&
    a.user?.uuid === b.user?.uuid &&
    a.automation?.uuid === b.automation?.uuid &&
    a.device?.uuid === b.device?.uuid;

// The changes, newest first, as [{ day, entries: [{ key, at, via, user, automation, device, changes }] }]
export function history_days(changes) {
    const days = [];

    changes.forEach((change, index) => {
        const day = day_text(change.at);

        if (days.at(-1)?.day !== day) {
            days.push({ day, entries: [] });
        }

        const entries = days.at(-1).entries;
        const last = entries.at(-1);

        if (last && made_together(last, change)) {
            last.changes.push(change);
        } else {
            entries.push({ ...change, key: index, changes: [change] });
        }
    });

    return days;
}

// The field's ability, as the catalog has it, or null for a field it doesn't know
const ability_of = (abilities, field) => (abilities[field] ? { field, ...abilities[field] } : null);

export const is_color = (abilities, change) => ability_of(abilities, change.field)?.control?.type === 'color';

// e.g. "Turned on", "Brightness 40%", "Effect Rainbow". The device names its modes' settings.
export function change_text(device, abilities, change) {
    const ability = ability_of(abilities, change.field);

    if (!ability?.control) {
        return `${change.field} ${change.value}`;
    }

    if (ability.control.type === 'toggle') {
        return change.value ? 'Turned on' : 'Turned off';
    }

    return `${ability.control.label} ${value_text(device, ability, change.value)}`;
}

// e.g. "You", "Ann, through Google Home", "Automation “Warm evening”", "Scene “Movie night”"
export function who_text(entry, my_uuid) {
    const person = !entry.user ? 'Someone who has left' : entry.user.uuid === my_uuid ? 'You' : entry.user.name;

    switch (entry.via) {
        case 'app':
            return person;
        case 'google':
            return `${person}, through Google Home`;
        case 'assistant':
            return `${person}, through an assistant`;
        case 'automation':
            if (!entry.automation) {
                return 'An automation that was deleted';
            }

            return `${entry.automation.is_scene ? 'Scene' : 'Automation'} “${entry.automation.name}”`;
        default:
            return 'The device itself';
    }
}
