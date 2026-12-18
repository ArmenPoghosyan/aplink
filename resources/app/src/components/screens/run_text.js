// What an automation's run history says of each run (the website's
// Components/Automations/RunHistory.vue): what set it off, the states it set,
// and when. A timer that went off over and over, like a Loop's rounds, is one run.
//
// `context` is { automation, find_device(uuid), abilities, my_uuid }.
import { value_text } from '@/lib/devices';
import { clock_text } from '@/lib/time';

// The days of the week, ISO numbered: 1 is Monday
const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

// The icon of the timer block that went off, by its type
const TIMER_ICONS = { every: 'update', at: 'alarm', between: 'schedule', sleep: 'hourglass-top', loop: 'repeat' };

// How long an Every or a Sleep block counts, e.g. "5 minutes", "1 hour"
const duration_text = ({ amount, unit }) => `${amount} ${amount === 1 ? unit.slice(0, -1) : unit}`;

// A time of day, e.g. "07:30", "Sunset", "Sunrise +20 min", "Sunset −15 min"
function time_text({ when = 'time', time = '00:00', offset = 0 }) {
    if (when === 'time') {
        return time;
    }

    const sun = when === 'sunrise' ? 'Sunrise' : 'Sunset';

    return offset ? `${sun} ${offset > 0 ? '+' : '−'}${Math.abs(offset)} min` : sun;
}

// e.g. "Every day", "Weekdays", "Weekends", "Mon, Wed, Fri"
function days_text(days = [1, 2, 3, 4, 5, 6, 7]) {
    const sorted = [...days].sort().join();

    if (sorted === '1,2,3,4,5,6,7') {
        return 'Every day';
    }

    if (sorted === '1,2,3,4,5') {
        return 'Weekdays';
    }

    if (sorted === '6,7') {
        return 'Weekends';
    }

    return WEEKDAYS.filter((day, index) => days.includes(index + 1)).join(', ');
}

// e.g. "On", "Brightness 60%", "Temperature 26°C"
function state_text(device, abilities, field, value) {
    const ability = abilities[field] ? { field, ...abilities[field] } : null;

    if (!ability?.control) {
        return `${field} ${value}`;
    }

    if (ability.control.type === 'toggle') {
        return value ? 'On' : 'Off';
    }

    return `${ability.control.label} ${value_text(device ?? {}, ability, value)}`;
}

// e.g. "Lamp: On, Brightness 60%". `name` is the device's own, once it's gone.
function device_states_text(uuid, name, state, { find_device, abilities }) {
    const device = find_device(uuid);
    const states = Object.entries(state).map(([field, value]) => state_text(device, abilities, field, value));

    return `${device?.name ?? name ?? 'A removed device'}: ${states.join(', ')}`;
}

// Who ran or stopped it: "you", a name, or "someone who has left"
function person_text(run, my_uuid) {
    if (!run.user) {
        return 'someone who has left';
    }

    return run.user.uuid === my_uuid ? 'you' : run.user.name;
}

// What a timer block that went off says, e.g. "At 07:30 · Weekdays"
function timer_text(block) {
    switch (block?.type) {
        case 'every':
            return `Every ${duration_text(block.data)}`;
        case 'at':
            return `At ${time_text(block.data)} · ${days_text(block.data.days)}`;
        case 'between':
            return `Between ${time_text(block.data.from)} and ${time_text(block.data.to)}: it turned`;
        case 'sleep':
            return `A sleep of ${duration_text(block.data)} ended`;
        case 'loop':
            return `A loop, every ${duration_text(block.data)}`;
        default:
            return 'A timer went off';
    }
}

// What set the run off: { icon, text }, the icon a MaterialIcons one
export function cause_of(run, context) {
    const { automation, my_uuid } = context;

    switch (run.cause) {
        case 'change':
            return { icon: 'sensors', text: device_states_text(run.device?.uuid, run.device?.name, run.changed, context) };

        case 'timer': {
            const block = automation.blocks.find((candidate) => candidate.id === run.block_id);

            return { icon: TIMER_ICONS[block?.type] ?? 'schedule', text: timer_text(block) };
        }

        case 'run_now':
            return automation.is_scene
                ? { icon: 'auto-awesome', text: `Set by ${person_text(run, my_uuid)}` }
                : { icon: 'play-arrow', text: `Run now by ${person_text(run, my_uuid)}` };

        case 'scene_block':
            return { icon: 'auto-awesome', text: 'Set by a Scene block' };

        case 'stopped':
            return { icon: 'stop-circle', text: `Stopped by ${person_text(run, my_uuid)}: its devices put back` };

        default:
            return { icon: 'save', text: 'The board was saved' };
    }
}

// What the run set, e.g. "Lamp: On, Brightness 60% · Fan: Off"
export function did_text(run, context) {
    const devices = Object.entries(run.states);

    if (!devices.length) {
        return 'No states set';
    }

    return devices.map(([uuid, state]) => device_states_text(uuid, null, state, context)).join(' · ');
}

// e.g. "14:32", or "14:00–14:05 · 300 times"
export const when_text = (run) =>
    run.rounds > 1 ? `${clock_text(run.started_at)}–${clock_text(run.at)} · ${run.rounds} times` : clock_text(run.at);
