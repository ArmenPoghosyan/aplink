// The dashboard's sections, as the website's Pages/Homes/Show.vue makes them:
// each room, then what's in no room, each with its tiles. A section's tiles
// are its devices, scenes and groups mixed, in their order, without what's in
// the groups. Each section's tiles, and each open group's, are a list, laid
// out on a grid of its own (lib/tile_layout.js).
import { by_position } from '@/store/devices';

const GROUP_LIST_PREFIX = 'group-';

// The name of an open group's list, whose tiles are dragged around inside it
export const group_list = (group_uuid) => `${GROUP_LIST_PREFIX}${group_uuid}`;

export const is_group_list = (list) => list.startsWith(GROUP_LIST_PREFIX);

// The group whose list it is
export const group_of_list = (list) => list.slice(GROUP_LIST_PREFIX.length);

// A section of the page: its room, its devices, and its tiles. `in_section(room_uuid)` says what's in it.
function make_section({ devices, scenes, groups }, key, name, room_uuid, in_section) {
    // A device or scene whose group is gone, deleted elsewhere, is among the others
    const group_uuids = new Set(groups.map((group) => group.uuid));
    const in_group = (item) => group_uuids.has(item.group_uuid);

    const section_devices = devices.filter((device) => in_section(device.room_uuid));
    const section_scenes = scenes.filter((scene) => in_section(scene.room_uuid));
    const section_groups = groups.filter((group) => in_section(group.room_uuid));
    const loose = [...section_devices, ...section_scenes].filter((item) => !in_group(item));

    return { key, name, room_uuid, devices: section_devices, tiles: [...loose, ...section_groups].sort(by_position) };
}

// Each room, then what's in no room. With no rooms at all there is one
// untitled section of everything.
export function make_sections({ rooms, devices, scenes, groups }) {
    const home = { devices, scenes, groups };
    const room_uuids = new Set(rooms.map((room) => room.uuid));

    const list = rooms.map((room) =>
        make_section(home, `room-${room.uuid}`, room.name, room.uuid, (room_uuid) => room_uuid === room.uuid),
    );
    const without_room = make_section(home, 'no-room', 'Not in a room', null, (room_uuid) => !room_uuids.has(room_uuid));

    if (!list.length) {
        return [{ ...without_room, key: 'devices', name: '' }];
    }

    if (without_room.tiles.length) {
        list.push(without_room);
    }

    return list;
}

// The grid a list's tiles are on: its room's or group's uuid, null for what's in no room
export const grid_of_list = (list, sections) =>
    is_group_list(list) ? group_of_list(list) : (sections.find((section) => section.key === list)?.room_uuid ?? null);
