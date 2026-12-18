// A device's controls sorted by kind, as the device screen lays them out
// (resources/js/Components/Devices/DeviceSheet.vue), and the changes its
// controls send.
import { device_controls, find_control, is_on, shown_modes } from '@/lib/devices';
import { use_devices } from '@/store/devices';

// The control types that have a control of their own; any other is a reading
const CONTROLLED = ['toggle', 'slider', 'color', 'mode'];

// { controls, toggle, sliders, color, modes, readings, chartable, has_history }
export function device_parts(device, abilities) {
    const controls = device_controls(device, abilities);
    const of_type = (type) => controls.filter((ability) => ability.control.type === type);

    // Abilities without a known control are shown as plain values
    const readings = controls.filter((ability) => !CONTROLLED.includes(ability.control.type));

    return {
        controls,
        toggle: find_control(device, abilities, 'toggle'),
        sliders: of_type('slider'),
        color: find_control(device, abilities, 'color'),
        // An effect's speed only while it runs one, right under it
        modes: shown_modes(device, of_type('mode')),
        readings,
        // Those with a chart
        chartable: readings.filter((reading) => reading.control.type === 'reading'),
        // Readings aren't in the history, so a sensor has none to show
        has_history: readings.length < controls.length,
    };
}

// Picking a colour or a mode's setting switches the device on to show it
export function set_and_switch_on(device, abilities, field, value) {
    const toggle = find_control(device, abilities, 'toggle');
    const switched_on = toggle && !is_on(device, abilities) ? { [toggle.field]: true } : {};

    use_devices.getState().set_state(device.uuid, { [field]: value, ...switched_on });
}
