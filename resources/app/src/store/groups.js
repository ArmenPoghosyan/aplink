// The dashboard's groups: named tiles that hold devices and scenes of one room.
// A group doesn't list what's in it: each device and scene has its group_uuid.
import { useMemo } from 'react';
import { create } from 'zustand';
import { api } from '@/api';
import { use_automations } from '@/store/automations';
import { by_position, use_devices } from '@/store/devices';

// The given devices and scenes are in the group and its room, the others leave it
const place = (group, uuids) => {
    const placed = { group_uuid: group.uuid, room_uuid: group.room_uuid, uuids };

    use_devices.getState().place_in_group(placed);
    use_automations.getState().place_in_group(placed);
};

// A group's devices and scenes, in their order inside it
export const items_of = (group_uuid, devices, automations) =>
    [
        ...devices.filter((device) => device.group_uuid === group_uuid),
        ...automations.filter((scene) => scene.group_uuid === group_uuid),
    ].sort(by_position);

export const use_groups = create((set, get) => ({
    groups: [],

    find(uuid) {
        return get().groups.find((group) => group.uuid === uuid) ?? null;
    },

    // From /init
    set_all(groups) {
        set({ groups });
    },

    put(group) {
        set({ groups: [...get().groups.filter((existing) => existing.uuid !== group.uuid), group] });
    },

    // { uuid: position }, for the groups dragged to new places
    set_positions(positions) {
        set({
            groups: get().groups.map((group) => (group.uuid in positions ? { ...group, position: positions[group.uuid] } : group)),
        });
    },

    // Its room was deleted: it's in none, and so is what's in it
    leave_room(room_uuid) {
        set({ groups: get().groups.map((group) => (group.room_uuid === room_uuid ? { ...group, room_uuid: null } : group)) });
    },

    // A group of the given devices and scenes, which move into its room.
    // Resolves to the group; throws on failure.
    async create({ home_uuid, room_uuid, name, items }) {
        const { data } = await api.post(`homes/${home_uuid}/groups`, { name, room_uuid, items });

        get().put(data.group);
        place(data.group, items);

        return data.group;
    },

    // Any of name, room_uuid and items, which are then exactly what's in it.
    // What's in it moves to its room. Throws on failure.
    async update(uuid, changes) {
        const group = get().find(uuid);
        const items = changes.items ?? items_of(uuid, use_devices.getState().devices, use_automations.getState().automations).map((item) => item.uuid);
        const { data } = await api.patch(`homes/${group.home_uuid}/groups/${uuid}`, changes);

        get().put(data.group);
        place(data.group, items);
    },

    // What was in it stays in its room, among the others. Throws on failure.
    async remove(group) {
        await api.delete(`homes/${group.home_uuid}/groups/${group.uuid}`);

        set({ groups: get().groups.filter((each) => each.uuid !== group.uuid) });
        use_devices.getState().leave_group(group.uuid);
        use_automations.getState().leave_group(group.uuid);
    },
}));

// A home's groups
export function use_groups_in_home(home_uuid) {
    const groups = use_groups((state) => state.groups);

    return useMemo(() => groups.filter((group) => group.home_uuid === home_uuid), [groups, home_uuid]);
}

// A group's devices and scenes, in their order inside it, kept up to date
export function use_group_items(group_uuid) {
    const devices = use_devices((state) => state.devices);
    const automations = use_automations((state) => state.automations);

    return useMemo(() => items_of(group_uuid, devices, automations), [group_uuid, devices, automations]);
}
