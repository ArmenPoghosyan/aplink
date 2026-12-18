// The scenes of the home on show, under the rooms they're shown in on the
// dashboard, as the rooms are ordered there; those in no room come last. A home
// whose scenes are in no room at all shows them in one list. Each scene opens
// to its runs, is set on request, and is stopped while it's at work. The
// home's owners move a scene to another room. Scenes are made on the website.
import { useMemo, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { Text, useTheme } from 'react-native-paper';
import { PAGE_PADDING } from '@/components/dashboard/grid';
import AutomationRow from '@/components/screens/AutomationRow';
import EmptyState from '@/components/screens/EmptyState';
import MoveSceneDialog from '@/components/screens/MoveSceneDialog';
import { material } from '@/components/screens/icon_source';
import { use_automation_actions } from '@/components/screens/use_automation_actions';
import { pluralize } from '@/components/screens/words';
import { IconButton, Menu } from '@/components/touchables';
import { is_at_work, use_scenes_in_home } from '@/store/automations';
import { by_position, use_devices_in_home } from '@/store/devices';
import { use_current_home, use_rooms_of } from '@/store/homes';

export default function ScenesScreen() {
    const theme = useTheme();
    const home = use_current_home();
    const scenes = use_scenes_in_home(home?.uuid);
    const rooms = use_rooms_of(home?.uuid);
    const devices = use_devices_in_home(home?.uuid);
    const can_move = Boolean(home?.can_manage) && rooms.length > 0;

    // The scene whose room is being picked
    const [moving, set_moving] = useState(null);

    const sections = useMemo(() => scene_sections(scenes, rooms), [scenes, rooms]);
    const device_count = use_device_count(devices);

    if (!home) {
        return null;
    }

    if (!scenes.length) {
        return (
            <ScrollView contentContainerStyle={styles.page}>
                <EmptyState
                    icon="auto-awesome"
                    title="No scenes yet"
                    text="A scene sets several devices with one tap. Scenes are made on the website."
                />
            </ScrollView>
        );
    }

    // Each room's name and its scenes, one after the other, as the page's own
    // children, so each name sticks to the top while its room's scenes scroll by
    const page_parts = [];
    const sticky_parts = [];

    for (const section of sections) {
        if (section.name) {
            sticky_parts.push(page_parts.length);
            page_parts.push(
                <View key={`${section.key}-name`} style={[styles.room, { backgroundColor: theme.colors.background }]}>
                    <Text variant="titleMedium" numberOfLines={1}>
                        {section.name}
                    </Text>
                </View>,
            );
        }

        page_parts.push(
            <View key={section.key} style={styles.section}>
                {section.scenes.map((scene) => (
                    <SceneItem
                        key={scene.uuid}
                        scene={scene}
                        subtitle={pluralize(device_count(scene), 'device')}
                        can_move={can_move}
                        on_move={() => set_moving(scene)}
                    />
                ))}
            </View>,
        );
    }

    return (
        <ScrollView contentContainerStyle={styles.page} stickyHeaderIndices={sticky_parts}>
            {page_parts}

            <Text variant="bodySmall" style={[styles.hint, { color: theme.colors.onSurfaceVariant }]}>
                Scenes are made and changed on the website.
            </Text>

            <MoveSceneDialog scene={moving} rooms={rooms} on_dismiss={() => set_moving(null)} />
        </ScrollView>
    );
}

// [{ key, name, scenes }]: each room with scenes, in the rooms' order, then
// those in no room. With no scene in any room, one untitled list of them all.
function scene_sections(scenes, rooms) {
    const in_room = (room_uuid) => scenes.filter((scene) => scene.room_uuid === room_uuid).sort(by_position);
    const room_uuids = new Set(rooms.map((room) => room.uuid));

    const sections = rooms
        .map((room) => ({ key: room.uuid, name: room.name, scenes: in_room(room.uuid) }))
        .filter((section) => section.scenes.length);

    const loose = scenes.filter((scene) => !room_uuids.has(scene.room_uuid)).sort(by_position);

    if (!sections.length) {
        return [{ key: 'all', name: '', scenes: loose }];
    }

    if (loose.length) {
        sections.push({ key: 'no-room', name: 'Not in a room', scenes: loose });
    }

    return sections;
}

// device_count(scene): the devices its blocks set that are still in its home
function use_device_count(devices) {
    const device_uuids = useMemo(() => new Set(devices.map((device) => device.uuid)), [devices]);

    return (scene) => {
        const uuids = new Set(scene.blocks.flatMap((block) => block.data.devices ?? []));

        return [...uuids].filter((uuid) => device_uuids.has(uuid)).length;
    };
}

// A scene: Set now, Stop while it's at work, and for the home's owners a menu
// to move it to another room
function SceneItem({ scene, subtitle, can_move, on_move }) {
    const { running, run, stopping, stop } = use_automation_actions(scene);
    const [menu_open, set_menu_open] = useState(false);

    const move = () => {
        set_menu_open(false);
        on_move();
    };

    return (
        <AutomationRow automation={scene} icon="auto-awesome" tone="amber" subtitle={subtitle}>
            <IconButton
                icon={material('play-arrow')}
                accessibilityLabel={`Set ${scene.name} now`}
                disabled={running}
                loading={running}
                onPress={run}
            />

            {is_at_work(scene) ? (
                <IconButton
                    icon={material('stop')}
                    accessibilityLabel={`Stop ${scene.name}, and put its devices back as they were`}
                    disabled={stopping}
                    loading={stopping}
                    onPress={stop}
                />
            ) : null}

            {can_move ? (
                <Menu
                    visible={menu_open}
                    onDismiss={() => set_menu_open(false)}
                    anchorPosition="bottom"
                    anchor={
                        <IconButton
                            icon={material('more-vert')}
                            accessibilityLabel={`More for ${scene.name}`}
                            onPress={() => set_menu_open(true)}
                        />
                    }
                >
                    <Menu.Item leadingIcon={material('meeting-room')} title="Move to a room" onPress={move} />
                </Menu>
            ) : null}
        </AutomationRow>
    );
}

const styles = StyleSheet.create({
    page: {
        padding: PAGE_PADDING,
        paddingBottom: 32,
    },
    // A slim band as wide as the page, 12 over the room's scenes: stuck at the
    // top, it hides the scenes scrolling under it right to the page's edges
    room: {
        marginHorizontal: -PAGE_PADDING,
        paddingHorizontal: PAGE_PADDING + 4,
        paddingTop: 6,
        paddingBottom: 12,
    },
    // 24 before the next room's name, with that band's 6
    section: {
        gap: 12,
        marginBottom: 18,
    },
    hint: {
        marginTop: 6,
        textAlign: 'center',
    },
});
