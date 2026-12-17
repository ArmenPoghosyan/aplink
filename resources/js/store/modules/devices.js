// Every device the user can see, in the order they're arranged in, with their
// states. Controls respond at once: a change shows straight away, is sent in
// the background, and is rolled back if the device can't be reached.
import axios from 'axios';
import { Notify } from 'quasar';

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
// device decides what ends up on screen. Resolves to whether they were sent.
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
        return false;
    }

    try {
        const states = await send();

        for (const { uuid, is_latest } of sent) {
            if (is_latest() && states[uuid]) {
                commit('put_state', { uuid, state: states[uuid] });
            }
        }

        return true;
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

        return false;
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

        // The given devices take each other's places, in the given order
        reorder(state, uuids) {
            const by_uuid = new Map(state.devices.map((device) => [device.uuid, device]));
            const moved = uuids.map((uuid) => by_uuid.get(uuid));

            state.devices = state.devices.map((device) => (uuids.includes(device.uuid) ? moved.shift() : device));
        },

        // The given devices move into the room, the home's others leave it
        place_in_room(state, { home_uuid, room_uuid, uuids }) {
            for (const device of state.devices) {
                if (uuids.includes(device.uuid)) {
                    device.room_uuid = room_uuid;
                } else if (device.home_uuid === home_uuid && device.room_uuid === room_uuid) {
                    device.room_uuid = null;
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

        // A scene's states, on the devices that can take them now: each takes
        // the fields it has, and one that's offline is left as it is
        activate_scene(context, scene) {
            const changes_by_uuid = {};

            for (const [uuid, state] of Object.entries(scene.states)) {
                const device = context.getters.find(uuid);

                if (!device?.is_online || device.is_passive) {
                    continue;
                }

                const changes = Object.fromEntries(
                    Object.entries(state).filter(([field]) => device.abilities.includes(field)),
                );

                if (Object.keys(changes).length) {
                    changes_by_uuid[uuid] = changes;
                }
            }

            return apply(context, changes_by_uuid, async () => {
                const { data } = await axios.post(route('scenes.activate', scene.uuid));

                return Object.fromEntries(data.devices.map((device) => [device.uuid, device.state]));
            });
        },

        // Its name, room or colour family, e.g. { tone: 'rose' }
        async update({ commit }, { uuid, changes }) {
            const { data } = await axios.patch(route('devices.update', uuid), changes);

            commit('put', data.device);
        },

        // The devices take each other's places, and the home's order is saved
        // for everyone in it
        async reorder({ commit, getters }, { home_uuid, uuids }) {
            commit('reorder', uuids);

            try {
                await axios.patch(route('homes.devices.order', home_uuid), {
                    devices: getters.in_home(home_uuid).map((device) => device.uuid),
                });
            } catch {
                Notify.create({ type: 'negative', message: "Couldn't save the new order." });
            }
        },
    },
};
