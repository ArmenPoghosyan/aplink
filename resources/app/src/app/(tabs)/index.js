// The home on show: its devices, scenes and groups, room by room (the
// website's Pages/Homes/Show.vue). Tapping a device switches it, its arrow
// opens its controls, and a sideways drag dims it. Tapping a scene sets it, and
// a group opens, as wide as its room, to show what's in it.
//
// Each room's tiles, and each open group's, are on a grid four cells wide,
// where each tile is as big as it was made and stays where it was put, for
// everyone in the home (lib/tile_layout.js). Those who arrange the home hold
// a tile still to pick it up and move it, in its room or in its open group;
// let go without moving it, it shows how big it is, to make it bigger or
// smaller. Held over the middle of another tile for a moment, it can be
// dropped into it: on a group it joins it, and on a device or scene the two
// make a new group, named on the group screen. Groups never go into
// anything, and what's in a group is never merged. Everyone else holds a
// device to open its controls.
import { useCallback, useEffect, useLayoutEffect, useMemo, useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, useWindowDimensions, View } from 'react-native';
import { GestureDetector } from 'react-native-gesture-handler';
import { router, useNavigation } from 'expo-router';
import { useTheme } from 'react-native-paper';
import { DashboardContext, DraggingContext } from '@/components/dashboard/DashboardContext';
import { PAGE_PADDING } from '@/components/dashboard/grid';
import HeldTile from '@/components/dashboard/HeldTile';
import HomeSwitcher from '@/components/dashboard/HomeSwitcher';
import Logo from '@/components/Logo';
import NoDevices from '@/components/dashboard/NoDevices';
import { RoomHeader, RoomTiles } from '@/components/dashboard/RoomSection';
import RoomsHint from '@/components/dashboard/RoomsHint';
import { grid_of_list, group_of_list, is_group_list, make_sections } from '@/components/dashboard/sections';
import TileSizeDialog from '@/components/dashboard/TileSizeDialog';
import { use_reorder } from '@/components/dashboard/use_reorder';
import { lay_out, resize } from '@/lib/tile_layout';
import { use_app } from '@/store/app';
import { use_automations, use_scenes_in_home } from '@/store/automations';
import { use_devices, use_devices_in_home } from '@/store/devices';
import { items_of, use_groups, use_groups_in_home } from '@/store/groups';
import { use_current_home, use_homes, use_rooms_of } from '@/store/homes';
import { notify } from '@/store/notices';

// All of a device's controls
const open_device = (uuid) => router.push(`/device/${uuid}`);

// A group's devices and scenes, in their order inside it, as they are now
const group_items = (group_uuid) => items_of(group_uuid, use_devices.getState().devices, use_automations.getState().automations);

export default function HomeScreen() {
    const theme = useTheme();
    const navigation = useNavigation();
    const window_width = useWindowDimensions().width;

    const home = use_current_home();
    const home_uuid = home?.uuid;
    const can_manage = Boolean(home?.can_manage);
    const has_other_homes = use_homes((state) => state.homes.length > 1);

    const rooms = use_rooms_of(home_uuid);
    const devices = use_devices_in_home(home_uuid);
    const scenes = use_scenes_in_home(home_uuid);
    const groups = use_groups_in_home(home_uuid);
    const sections = useMemo(() => make_sections({ rooms, devices, scenes, groups }), [rooms, devices, scenes, groups]);

    // The header: the logo's mark, then the home's name, which switches homes when there are others
    useLayoutEffect(() => {
        navigation.setOptions({
            headerLeft: header_logo,
            headerTitle: has_other_homes ? () => <HomeSwitcher /> : (home?.name ?? ''),
        });
    }, [navigation, has_other_homes, home?.name]);

    // The groups open on this page, by uuid
    const [open_groups, set_open_groups] = useState({});
    const toggle_group = useCallback((uuid) => set_open_groups((open) => ({ ...open, [uuid]: !open[uuid] })), []);

    const find_group = (uuid) => groups.find((group) => group.uuid === uuid) ?? null;

    // A list's tiles in their order now, a section's or an open group's, and where they are on its grid
    const tiles_of = (list) =>
        is_group_list(list) ? group_items(group_of_list(list)) : (sections.find((section) => section.key === list)?.tiles ?? []);

    const layout_of = (list) => lay_out(tiles_of(list), grid_of_list(list, sections));

    // Where a list's tiles are, saved for everyone in the home
    const save_layout = (list, layout) => use_homes.getState().layout(home_uuid, grid_of_list(list, sections), layout);

    // The tile whose size is shown, and the list it's in: { list, uuid }
    const [sizing, set_sizing] = useState(null);
    const sized_tile = sizing ? (tiles_of(sizing.list).find((tile) => tile.uuid === sizing.uuid) ?? null) : null;
    const sized_place = sized_tile ? layout_of(sizing.list)[sized_tile.uuid] : null;

    const set_size = (w, h) => save_layout(sizing.list, resize(layout_of(sizing.list), sizing.uuid, w, h));

    // Dropped on a group, a device or a scene goes into it. Dropped on
    // another, the two make a new group, named on the group screen.
    const merge = async (list, uuid, target_uuid) => {
        const group = find_group(target_uuid);

        if (!group) {
            const room_uuid = sections.find((section) => section.key === list)?.room_uuid;

            router.push({
                pathname: '/group/[uuid]',
                params: { uuid: 'new', items: [target_uuid, uuid].join(','), ...(room_uuid ? { room_uuid } : {}) },
            });
            return;
        }

        try {
            await use_groups.getState().update(group.uuid, { items: [...group_items(group.uuid).map((item) => item.uuid), uuid] });
            notify(`Added to ${group.name}.`);
        } catch {
            notify(`Couldn't add it to ${group.name}. Try again.`, 'negative');
        }
    };

    // Moving devices, scenes and groups around their grids, saved for
    // everyone in the home. Let go without moving, a tile shows its size.
    const { dragging, reorder, gesture } = use_reorder({
        enabled: can_manage,
        layout_of,
        on_drop: save_layout,
        on_hold: (list, uuid) => set_sizing({ list, uuid }),
        // Into a group in a room, not a group into anything
        can_merge: (list, uuid) => !is_group_list(list) && !find_group(uuid),
        on_merge: merge,
    });

    const dashboard = useMemo(
        () => ({ can_manage, open_groups, toggle_group, open_device, reorder }),
        [can_manage, open_groups, toggle_group, reorder],
    );

    // Pulling the page down loads everything again
    const [refreshing, set_refreshing] = useState(false);

    const refresh = async () => {
        set_refreshing(true);

        try {
            await use_app.getState().refresh();
        } catch {
            notify("Couldn't refresh. Try again.", 'negative');
        } finally {
            set_refreshing(false);
        }
    };

    // The device, scene or group being moved, drawn under the finger
    const held_tile = dragging
        ? (devices.find((device) => device.uuid === dragging.key) ??
          scenes.find((scene) => scene.uuid === dragging.key) ??
          find_group(dragging.key))
        : null;

    const content_width = window_width - 2 * PAGE_PADDING;

    // A room's name stuck at the top of the page covers the tiles scrolling
    // under it, so none is picked up there (use_reorder.js)
    const [header_height, set_header_height] = useState(0);
    const on_header_layout = useCallback((event) => set_header_height(event.nativeEvent.layout.height), []);
    const has_room_names = sections.some((section) => section.name);

    useEffect(() => {
        reorder.set_covered_top(has_room_names ? header_height : 0);
    }, [reorder, has_room_names, header_height]);

    // Each room's name, then its tiles. The names are the page's own children,
    // which is what lets them stick to its top while their room scrolls by.
    const page_parts = [];
    const sticky_parts = [];

    if (!rooms.length && can_manage) {
        page_parts.push(
            <View key="rooms-hint" style={styles.hint}>
                <RoomsHint />
            </View>,
        );
    }

    for (const section of sections) {
        if (section.name) {
            sticky_parts.push(page_parts.length);
            page_parts.push(<RoomHeader key={`${section.key}-name`} section={section} on_layout={on_header_layout} />);
        }

        page_parts.push(<RoomTiles key={section.key} section={section} width={content_width} />);
    }

    if (!home) {
        return null;
    }

    return (
        <DashboardContext.Provider value={dashboard}>
            <DraggingContext.Provider value={dragging}>
                {/* Holding a tile still anywhere on the page picks it up */}
                <GestureDetector gesture={gesture}>
                    <View ref={reorder.set_root} collapsable={false} style={[styles.screen, { backgroundColor: theme.colors.background }]}>
                        <ScrollView
                            ref={reorder.set_scroll_view}
                            contentContainerStyle={styles.page}
                            scrollEnabled={!dragging}
                            scrollEventThrottle={16}
                            onScroll={reorder.on_scroll}
                            onLayout={reorder.on_viewport_layout}
                            onContentSizeChange={reorder.on_content_size}
                            stickyHeaderIndices={devices.length ? sticky_parts : []}
                            refreshControl={
                                <RefreshControl
                                    refreshing={refreshing}
                                    enabled={!dragging}
                                    colors={[theme.colors.primary]}
                                    tintColor={theme.colors.primary}
                                    progressBackgroundColor={theme.colors.surfaceContainerHigh}
                                    onRefresh={refresh}
                                />
                            }
                        >
                            {devices.length ? page_parts : <NoDevices />}
                        </ScrollView>

                        {held_tile && dragging.held ? <HeldTile tile={held_tile} held={dragging.held} /> : null}
                    </View>
                </GestureDetector>

                <TileSizeDialog
                    tile={sized_tile}
                    place={sized_place}
                    on_size={set_size}
                    on_open={open_device}
                    on_dismiss={() => set_sizing(null)}
                />
            </DraggingContext.Provider>
        </DashboardContext.Provider>
    );
}

// The logo's mark at the header's start, as on the website
const header_logo = () => <Logo mark_only height={26} style={styles.header_logo} />;

const styles = StyleSheet.create({
    screen: {
        flex: 1,
    },
    header_logo: {
        marginLeft: 16,
    },
    // The rooms space themselves (RoomSection.js)
    page: {
        padding: PAGE_PADDING,
        paddingBottom: 48,
    },
    hint: {
        marginBottom: 24,
    },
});
