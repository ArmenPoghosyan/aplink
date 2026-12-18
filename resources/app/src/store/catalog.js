// What the server knows about devices in general: the device types (name,
// icon, colour family), the abilities with how each one is controlled, and the
// colour families a device can be shown in
import { create } from 'zustand';

const UNKNOWN_TYPE = { name: 'Device', icon: 'sym_r_devices', tone: 'cyan' };

export const use_catalog = create((set, get) => ({
    device_types: {},
    abilities: {},
    tones: [],

    // From /init
    set({ device_types, abilities, tones }) {
        set({ device_types, abilities, tones });
    },

    // A device's type, or a plain one for a type the server doesn't know
    type_of(device) {
        return get().device_types[device?.type] ?? UNKNOWN_TYPE;
    },
}));
