// The automations and the scenes of the user's homes. A scene is set only by
// hand (is_scene) and shown on the dashboard among the devices: in a room or
// in none, at its position, maybe in a group. The app has no board builder:
// they're switched on and off, set, stopped, and their runs looked at.
import { useMemo } from 'react';
import { create } from 'zustand';
import { api } from '@/api';

const by_name = (a, b) => a.name.localeCompare(b.name);

// The list with `change(automation)` merged into each automation `matches(automation)` picks
const changed = (automations, matches, change) =>
    automations.map((automation) => (matches(automation) ? { ...automation, ...change(automation) } : automation));

export const use_automations = create((set, get) => ({
    automations: [],

    find(uuid) {
        return get().automations.find((automation) => automation.uuid === uuid) ?? null;
    },

    // From /init
    set_all(automations) {
        set({ automations });
    },

    // In place of the one with its uuid, or added
    put(automation) {
        set({ automations: [...get().automations.filter((each) => each.uuid !== automation.uuid), automation].sort(by_name) });
    },

    // { uuid, timers: { <block id>: <ISO time> } }: whether its Sleeps and Loops are at work
    set_timers({ uuid, timers }) {
        set({ automations: changed(get().automations, (automation) => automation.uuid === uuid, () => ({ timers })) });
    },

    // { uuid: place }, for the scenes moved or resized on the dashboard (lib/tile_layout.js)
    set_places(places) {
        set({
            automations: changed(
                get().automations,
                (automation) => automation.uuid in places,
                (automation) => ({ place: places[automation.uuid] }),
            ),
        });
    },

    // The given scenes move into the room, the home's others leave it. Those
    // that move leave their dashboard group, which stays where it is.
    place_in_room({ home_uuid, room_uuid, uuids }) {
        set({
            automations: get().automations.map((scene) => {
                const moves_in = uuids.includes(scene.uuid) && scene.room_uuid !== room_uuid;
                const moves_out = !uuids.includes(scene.uuid) && scene.home_uuid === home_uuid && scene.room_uuid === room_uuid;

                return moves_in || moves_out ? { ...scene, room_uuid: moves_in ? room_uuid : null, group_uuid: null } : scene;
            }),
        });
    },

    leave_room(room_uuid) {
        set({ automations: changed(get().automations, (scene) => scene.room_uuid === room_uuid, () => ({ room_uuid: null })) });
    },

    // The given scenes are in the group and its room, the others leave it
    place_in_group({ group_uuid, room_uuid, uuids }) {
        set({
            automations: get().automations.map((scene) => {
                if (uuids.includes(scene.uuid)) {
                    return { ...scene, group_uuid, room_uuid };
                }

                return scene.group_uuid === group_uuid ? { ...scene, group_uuid: null } : scene;
            }),
        });
    },

    leave_group(group_uuid) {
        set({ automations: changed(get().automations, (scene) => scene.group_uuid === group_uuid, () => ({ group_uuid: null })) });
    },

    // is_enabled, or a scene's room_uuid. Throws on failure.
    async update(uuid, changes) {
        const { data } = await api.patch(`automations/${uuid}`, changes);

        get().put(data.automation);
    },

    // Runs it by hand, or sets the scene, as the devices are now. A scene whose
    // Sleeps or Loops are at work then can be stopped. Throws on failure.
    async run(uuid) {
        const { data } = await api.post(`automations/${uuid}/run`);

        get().set_timers({ uuid, timers: data.timers });
    },

    // Stops a scene that's at work, and puts back the states it changed. Throws on failure.
    async stop(uuid) {
        await api.post(`automations/${uuid}/stop`);

        get().set_timers({ uuid, timers: {} });
    },
}));

// Whether a scene's Sleeps or Loops are at work, so it can be stopped
export const is_at_work = (scene) => Object.keys(scene.timers ?? {}).length > 0;

// One automation or scene, kept up to date: null when it's gone
export const use_automation = (uuid) =>
    use_automations((state) => state.automations.find((automation) => automation.uuid === uuid) ?? null);

// A home's automations, without its scenes, by name
export function use_automations_in_home(home_uuid) {
    const automations = use_automations((state) => state.automations);

    return useMemo(
        () => automations.filter((automation) => automation.home_uuid === home_uuid && !automation.is_scene),
        [automations, home_uuid],
    );
}

// A home's scenes, by name
export function use_scenes_in_home(home_uuid) {
    const automations = use_automations((state) => state.automations);

    return useMemo(
        () => automations.filter((automation) => automation.home_uuid === home_uuid && automation.is_scene),
        [automations, home_uuid],
    );
}
