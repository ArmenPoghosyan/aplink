// What the server knows about devices in general: the device types (name,
// icon, colour family), the abilities with how each one is controlled, and
// the colour families a device can be shown in
const UNKNOWN_TYPE = { name: 'Device', icon: 'sym_r_devices', tone: 'cyan' };

export default {
    namespaced: true,

    state: () => ({
        device_types: {},
        abilities: {},
        tones: [],
    }),

    getters: {
        // A device's type, or a plain one for a type the server doesn't know
        type_of: (state) => (device) => state.device_types[device?.type] ?? UNKNOWN_TYPE,
    },

    mutations: {
        set(state, { device_types, abilities, tones }) {
            state.device_types = device_types;
            state.abilities = abilities;
            state.tones = tones;
        },
    },
};
