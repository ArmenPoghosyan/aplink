// Every device the user can see, in the order they're arranged in, with their
// states. Controls respond at once: a change shows straight away, is sent in
// the background, and is rolled back if the device can't be reached.
import { useMemo } from 'react';
import { create } from 'zustand';
import { api, error_message } from '@/api';
import { notify } from '@/store/notices';

// As the server sends them: by where they were dragged to, then the others by name
export const by_position = (a, b) => (a.position ?? Infinity) - (b.position ?? Infinity) || a.name.localeCompare(b.name);

// Changes still on their way to the boards, by device uuid, so that a refresh
// in the meantime doesn't undo them on screen
const pending = new Map();

// The device as the server sent it, with the changes still on their way on top
const with_pending = (device) => ({
    ...device,
    state: { ...device.state, ...pending.get(device.uuid)?.state },
});

// The list with `change(device)` merged into each device `matches(device)` picks
const changed = (devices, matches, change) =>
    devices.map((device) => (matches(device) ? { ...device, ...change(device) } : device));

export const use_devices = create((set, get) => ({
    devices: [],

    find(uuid) {
        return get().devices.find((device) => device.uuid === uuid) ?? null;
    },

    // From /init
    set_all(devices) {
        set({ devices: devices.map(with_pending) });
    },

    // As the server saved it
    put(device) {
        set({ devices: changed(get().devices, (each) => each.uuid === device.uuid, () => with_pending(device)) });
    },

    put_state(uuid, state) {
        set({ devices: changed(get().devices, (device) => device.uuid === uuid, () => ({ state })) });
    },

    // Pushed by the server: the fields that changed, under the changes still on their way
    merge_state({ uuid, state: changes }) {
        set({
            devices: changed(
                get().devices,
                (device) => device.uuid === uuid,
                (device) => ({ state: { ...device.state, ...changes, ...pending.get(uuid)?.state } }),
            ),
        });
    },

    // Pushed by the server: the board came online or went offline, and so did its devices
    set_board_status({ uuid, is_online, last_active }) {
        set({
            devices: changed(
                get().devices,
                (device) => device.board.uuid === uuid,
                (device) => ({ is_online, board: { ...device.board, last_active } }),
            ),
        });
    },

    // { uuid: position }, for the devices dragged to new places
    set_positions(positions) {
        set({
            devices: changed(get().devices, (device) => device.uuid in positions, (device) => ({ position: positions[device.uuid] }))
                .sort(by_position),
        });
    },

    // The given devices move into the room, the home's others leave it. Those
    // that move leave their dashboard group, which stays where it is.
    place_in_room({ home_uuid, room_uuid, uuids }) {
        set({
            devices: get().devices.map((device) => {
                const moves_in = uuids.includes(device.uuid) && device.room_uuid !== room_uuid;
                const moves_out = !uuids.includes(device.uuid) && device.home_uuid === home_uuid && device.room_uuid === room_uuid;

                return moves_in || moves_out ? { ...device, room_uuid: moves_in ? room_uuid : null, group_uuid: null } : device;
            }),
        });
    },

    // Its room was deleted: it's in none
    leave_room(room_uuid) {
        set({ devices: changed(get().devices, (device) => device.room_uuid === room_uuid, () => ({ room_uuid: null })) });
    },

    // The given devices are in the group and its room, the others leave it
    place_in_group({ group_uuid, room_uuid, uuids }) {
        set({
            devices: get().devices.map((device) => {
                if (uuids.includes(device.uuid)) {
                    return { ...device, group_uuid, room_uuid };
                }

                return device.group_uuid === group_uuid ? { ...device, group_uuid: null } : device;
            }),
        });
    },

    // Its group was deleted: it stays in its room, among the others
    leave_group(group_uuid) {
        set({ devices: changed(get().devices, (device) => device.group_uuid === group_uuid, () => ({ group_uuid: null })) });
    },

    // Switches or sets one device, e.g. set_state(uuid, { on_off: true })
    set_state(uuid, changes) {
        return apply({ [uuid]: changes }, async () => {
            const { data } = await api.patch(`devices/${uuid}/state`, { state: changes });

            return { [uuid]: data.device.state };
        });
    },

    // Several devices in one request: each board gets one message for all of
    // its devices, so they switch together. { uuid: changes }
    set_states(changes_by_uuid) {
        return apply(changes_by_uuid, async () => {
            const { data } = await api.patch('devices/state', { devices: changes_by_uuid });

            return Object.fromEntries(data.devices.map((device) => [device.uuid, device.state]));
        });
    },

    // Its name, room or colour family, e.g. { tone: 'rose' }. Throws on failure.
    async update(uuid, changes) {
        const { data } = await api.patch(`devices/${uuid}`, changes);

        get().put(data.device);
    },
}));

// Shows { uuid: changes } at once and sends them with send(), which resolves
// to { uuid: state } as the server saved it. Only the newest request of a
// device decides what ends up on screen.
async function apply(changes_by_uuid, send) {
    const store = use_devices.getState();

    const sent = Object.entries(changes_by_uuid).flatMap(([uuid, changes]) => {
        const device = store.find(uuid);

        if (!device) {
            return [];
        }

        const previous = { ...device.state };
        const entry = pending.get(uuid) ?? { state: {}, request: 0 };
        const request = ++entry.request;

        Object.assign(entry.state, changes);
        pending.set(uuid, entry);
        store.put_state(uuid, { ...device.state, ...changes });

        return [{ uuid, name: device.name, previous, is_latest: () => request === entry.request }];
    });

    if (!sent.length) {
        return;
    }

    try {
        const states = await send();

        for (const { uuid, is_latest } of sent) {
            if (is_latest() && states[uuid]) {
                use_devices.getState().put_state(uuid, states[uuid]);
            }
        }
    } catch (error) {
        for (const { uuid, previous, is_latest } of sent) {
            if (is_latest()) {
                use_devices.getState().put_state(uuid, previous);
            }
        }

        notify(error_message(error, `Couldn't update ${sent.map(({ name }) => name).join(', ')}.`), 'negative');
    } finally {
        for (const { uuid, is_latest } of sent) {
            if (is_latest()) {
                pending.delete(uuid);
            }
        }
    }
}

// One device, kept up to date: null when it's gone
export const use_device = (uuid) => use_devices((state) => state.devices.find((device) => device.uuid === uuid) ?? null);

// The devices of a home, in their order
export function use_devices_in_home(home_uuid) {
    const devices = use_devices((state) => state.devices);

    return useMemo(() => devices.filter((device) => device.home_uuid === home_uuid), [devices, home_uuid]);
}
