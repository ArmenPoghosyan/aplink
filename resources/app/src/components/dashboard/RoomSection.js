// A section of the dashboard (the website's .room-section), in two parts that
// the page lays out one after the other: its room's name with "Turn on all"
// and "Turn off all" (RoomHeader), which sticks to the top of the page while
// its room scrolls by, then its tiles, `width` wide (RoomTiles)
import { memo } from 'react';
import { StyleSheet, View } from 'react-native';
import { Text, useTheme } from 'react-native-paper';
import DashboardTile, { OpenGroup } from '@/components/dashboard/DashboardTile';
import { PAGE_PADDING, TILE_RADIUS } from '@/components/dashboard/grid';
import SwitchAll from '@/components/dashboard/SwitchAll';
import TileGrid from '@/components/dashboard/TileGrid';

// `on_layout` tells how tall it is, which is how much of the page it covers once stuck
export const RoomHeader = memo(function RoomHeader({ section, on_layout }) {
    const theme = useTheme();

    // As wide as the page, so the tiles scrolling under it are hidden right to its edges
    return (
        <View style={[styles.header, { backgroundColor: theme.colors.background }]} onLayout={on_layout}>
            <Text variant="titleMedium" numberOfLines={1} style={styles.name}>
                {section.name}
            </Text>
            <SwitchAll devices={section.devices} />
        </View>
    );
});

export const RoomTiles = memo(function RoomTiles({ section, width }) {
    const theme = useTheme();

    return (
        <View style={styles.tiles}>
            {section.tiles.length ? (
                <TileGrid
                    list={section.key}
                    grid={section.room_uuid}
                    tiles={section.tiles}
                    width={width}
                    Tile={DashboardTile}
                    Panel={OpenGroup}
                />
            ) : (
                <View style={[styles.empty, { borderColor: theme.colors.outlineVariant }]}>
                    <Text variant="bodyMedium" style={{ color: theme.colors.onSurfaceVariant }}>
                        No devices here yet.
                    </Text>
                </View>
            )}
        </View>
    );
});

const styles = StyleSheet.create({
    header: {
        flexDirection: 'row',
        alignItems: 'center',
        justifyContent: 'space-between',
        gap: 12,
        // The row's 36, with a slim band round it: stuck at the top, the whole
        // header hides what scrolls under it, so it stays no taller than it needs
        minHeight: 48,
        marginHorizontal: -PAGE_PADDING,
        paddingHorizontal: PAGE_PADDING,
        paddingVertical: 6,
    },
    name: {
        flexShrink: 1,
    },
    // 16 under the room's name, with the header's own 6, and the gap before
    // the next room's name, which adds its own 6 above it
    tiles: {
        paddingTop: 10,
        marginBottom: 26,
    },
    empty: {
        alignItems: 'center',
        padding: 24,
        borderWidth: 1,
        borderStyle: 'dashed',
        borderRadius: TILE_RADIUS,
    },
});
