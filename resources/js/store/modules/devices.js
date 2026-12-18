// Every device the user can see, in the order they're arranged in, with their
// states. Controls respond at once: a change shows straight away, is sent in
// the background, and is rolled back if the device can't be reached.
import axios from 'axios';
import { Notify } from 'quasar';

// As the server sends them: by where they were dragged to, then the others by name
const by_position = (a, b) => (a.position ?? Infinity) - (b.position ?? Infinity) || a.name.localeCompare(b.name);

// Changes still on their way to the boards, by device uuid, so that a refresh
// in the meantime doesn't undo them on screen
const pending = new Map();

// The device as the server sent it, with the changes still on their way on top
const with_pending = (device) => ({
    ...device,
    state: { ...device.state, ...pending.get(device.uuid)?.state },
});

// Shows { uuid: changes } at once and sends them with send(), which resolves
// to { uuid: state } as the server saved it. Only the newest request of a
// device decides what ends up on screen.
async function apply({ getters, commit }, changes_by_uuid, send) {
    const sent = Object.entries(changes_by_uuid).flatMap(([uuid, changes]) => {
        const device = getters.find(uuid);

        if (!device) {
            return [];
        }

        const previous = { ...device.state };
        const entry = pending.get(uuid) ?? { state: {}, request: 0 };
        const request = ++entry.request;

        Object.assign(entry.state, changes);
        pending.set(uuid, entry);
        commit('put_state', { uuid, state: { ...device.state, ...changes } });

        return [{ uuid, name: device.name, previous, is_latest: () => request === entry.request }];
    });

    if (!sent.length) {
        return;
    }

    try {
        const states = await send();

        for (const { uuid, is_latest } of sent) {
            if (is_latest() && states[uuid]) {
                commit('put_state', { uuid, state: states[uuid] });
            }
        }
    } catch (error) {
        for (const { uuid, previous, is_latest } of sent) {
            if (is_latest()) {
                commit('put_state', { uuid, state: previous });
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
}

export default {
    namespaced: true,

    state: () => ({
        devices: [],
    }),

    getters: {
        find: (state) => (uuid) => state.devices.find((device) => device.uuid === uuid) ?? null,

        in_home: (state) => (home_uuid) => state.devices.filter((device) => device.home_uuid === home_uuid),

        // A board's devices, by name
        on_board: (state) => (board_uuid) =>
            state.devices
                .filter((device) => device.board.uuid === board_uuid)
                .sort((a, b) => a.name.localeCompare(b.name)),
    },

    mutations: {
        set_all(state, devices) {
            state.devices = devices.map(with_pending);
        },

        put(state, device) {
            const index = state.devices.findIndex((existing) => existing.uuid === device.uuid);

            if (index !== -1) {
                state.devices[index] = with_pending(device);
            }
        },

        put_state(state, { uuid, state: device_state }) {
            const device = state.devices.find((existing) => existing.uuid === uuid);

            if (device) {
                device.state = device_state;
            }
        },

        // Pushed by the server: the fields that changed, under the changes
        // still on their way
        merge_state(state, { uuid, state: changes }) {
            const device = state.devices.find((existing) => existing.uuid === uuid);

            if (device) {
                device.state = { ...device.state, ...changes, ...pending.get(uuid)?.state };
            }
        },

        // Pushed by the server: the board came online or went offline, and so did its devices
        set_board_status(state, { uuid, is_online, last_active }) {
            for (const device of state.devices) {
                if (device.board.uuid === uuid) {
                    device.is_online = is_online;
                    device.board.last_active = last_active;
                }
            }
        },

        // { uuid: position }, for the devices dragged to new places
        set_positions(state, positions) {
            for (const device of state.devices) {
                if (device.uuid in positions) {
                    device.position = positions[device.uuid];
                }
            }

            state.devices.sort(by_position);
        },

        // The given devices move into the room, the home's others leave it. Those
        // that move leave their dashboard group, which stays where it is.
        place_in_room(state, { home_uuid, room_uuid, uuids }) {
            for (const device of state.devices) {
                const moves_in = uuids.includes(device.uuid) && device.room_uuid !== room_uuid;
                const moves_out = !uuids.includes(device.uuid) && device.home_uuid === home_uuid && device.room_uuid === room_uuid;

                if (moves_in || moves_out) {
                    device.room_uuid = moves_in ? room_uuid : null;
                    device.group_uuid = null;
                }
            }
        },

        // The given devices are in the group and its room, the others leave it
        place_in_group(state, { group_uuid, room_uuid, uuids }) {
            for (const device of state.devices) {
                if (uuids.includes(device.uuid)) {
                    device.group_uuid = group_uuid;
                    device.room_uuid = room_uuid;
                } else if (device.group_uuid === group_uuid) {
                    device.group_uuid = null;
                }
            }
        },

        // Its group was deleted: it stays in its room, among the others
        leave_group(state, group_uuid) {
            for (const device of state.devices) {
                if (device.group_uuid === group_uuid) {
                    device.group_uuid = null;
                }
            }
        },

        leave_room(state, room_uuid) {
            for (const device of state.devices) {
                if (device.room_uuid === room_uuid) {
                    device.room_uuid = null;
                }
            }
        },
    },

    actions: {
        set_state(context, { uuid, changes }) {
            return apply(context, { [uuid]: changes }, async () => {
                const { data } = await axios.patch(route('devices.state', uuid), { state: changes });

                return { [uuid]: data.device.state };
            });
        },

        // Several devices in one request: each board gets one message for all
        // of its devices, so they switch together
        set_states(context, changes_by_uuid) {
            return apply(context, changes_by_uuid, async () => {
                const { data } = await axios.patch(route('devices.states'), { devices: changes_by_uuid });

                return Object.fromEntries(data.devices.map((device) => [device.uuid, device.state]));
            });
        },

        // Its name, room or colour family, e.g. { tone: 'rose' }
        async update({ commit }, { uuid, changes }) {
            const { data } = await axios.patch(route('devices.update', uuid), changes);

            commit('put', data.device);
        },
    },
};
