// A list of tiles on its grid, four cells wide (lib/tile_layout.js, the
// website's .tile-grid): a room's, or an open group's. Each tile is where its
// place puts it, as big as it says, and slides to a new place. An open
// group's panel, as wide as the grid, opens under its tile's rows, below any
// tile beside them, and what's under it moves down.
//
// While one of its tiles is being moved, the grid shows where it would land,
// an empty place, the others making room for it, and a tile held over long
// enough to drop into outlined; its open groups are drawn closed. `Tile`
// draws each tile and `Panel` an open group's panel. They're given so that
// the grid doesn't depend on the tiles, which have grids of their own.
import { memo, useCallback, useLayoutEffect, useMemo, useState } from 'react';
import { StyleSheet, useWindowDimensions, View } from 'react-native';
import { useTheme } from 'react-native-paper';
import Animated, { Easing, FadeIn, LinearTransition, useAnimatedStyle, withTiming } from 'react-native-reanimated';
import { use_dashboard, use_dragging } from '@/components/dashboard/DashboardContext';
import { grid_metrics, TILE_RADIUS } from '@/components/dashboard/grid';
import { clear_row, lay_out, place_rect } from '@/lib/tile_layout';

// How tiles slide to their new places, and grow or shrink to new sizes
const SLIDE = LinearTransition.duration(250).easing(Easing.bezier(0.2, 0, 0, 1));

// How an open group's panel shows
const SHOW_PANEL = FadeIn.duration(200);

// How far the outline of a merge target is from it
const RING_OFFSET = 6;

// `grid` names the grid: its room's or group's uuid, null for what's in no room
export default function TileGrid({ list, grid, tiles, width, Tile, Panel }) {
    const window_width = useWindowDimensions().width;
    const dragging = use_dragging();
    const { open_groups, reorder } = use_dashboard();
    const metrics = grid_metrics(width, window_width);

    const saved = useMemo(() => lay_out(tiles, grid), [tiles, grid]);
    const moving = dragging?.list === list;
    const layout = moving ? dragging.layout : saved;

    // The drag finds the grid on the screen, and its cells
    const set_view = useCallback((view) => reorder.set_grid_view(list, view), [reorder, list]);

    useLayoutEffect(() => {
        reorder.set_grid_metrics(list, grid_metrics(width, window_width));
    }, [reorder, list, width, window_width]);

    // Each open group's panel, under its tile's rows, top to bottom, and how tall each is
    const [panel_heights, set_panel_heights] = useState({});
    const panels = moving ? [] : open_panels(tiles, layout, open_groups);

    const set_panel_height = useCallback(
        (uuid, height) => set_panel_heights((heights) => (heights[uuid] === height ? heights : { ...heights, [uuid]: height })),
        [],
    );

    const panel_space = (panel) => (panel_heights[panel.uuid] ?? 0) + metrics.gap;

    // How far down a row starts: below the rows above it, and the panels opened at or above it
    const row_top = (row) =>
        row * (metrics.row_height + metrics.gap) +
        panels.filter((panel) => panel.row <= row).reduce((sum, panel) => sum + panel_space(panel), 0);

    const panel_top = (index) =>
        panels[index].row * (metrics.row_height + metrics.gap) +
        panels.slice(0, index).reduce((sum, panel) => sum + panel_space(panel), 0);

    const rect_of = (place) => ({ ...place_rect(place, metrics), y: row_top(place.y) });

    // As tall as its lowest tile or panel reaches
    const height = Math.max(
        0,
        ...tiles.filter((tile) => layout[tile.uuid]).map((tile) => {
            const rect = rect_of(layout[tile.uuid]);

            return rect.y + rect.height;
        }),
        ...panels.map((panel, index) => panel_top(index) + (panel_heights[panel.uuid] ?? 0)),
    );

    // The held tile's empty place first, so that the others are drawn over it as they make room
    const shown = moving ? [...tiles].sort((a, b) => (b.uuid === dragging.key) - (a.uuid === dragging.key)) : tiles;

    return (
        <View ref={set_view} collapsable={false} style={{ width: metrics.width, height }}>
            {shown.map((tile) => {
                const place = layout[tile.uuid];

                if (!place) {
                    return null;
                }

                const rect = rect_of(place);

                return (
                    <TileSlot
                        key={tile.uuid}
                        list={list}
                        tile={tile}
                        x={rect.x}
                        y={rect.y}
                        width={rect.width}
                        height={rect.height}
                        w={place.w}
                        h={place.h}
                        is_held={moving && dragging.key === tile.uuid}
                        is_target={moving && dragging.merge_target === tile.uuid}
                        Tile={Tile}
                    />
                );
            })}

            {panels.map((panel, index) => (
                <Animated.View
                    key={`panel-${panel.uuid}`}
                    layout={SLIDE}
                    entering={SHOW_PANEL}
                    style={[styles.panel, { top: panel_top(index), width: metrics.width }]}
                    onLayout={(event) => set_panel_height(panel.uuid, event.nativeEvent.layout.height)}
                >
                    <Panel group={panel.group} width={metrics.width} />
                </Animated.View>
            ))}
        </View>
    );
}

// The open groups among the `tiles`: { uuid, group, row }, each under its
// tile's rows and below any tile beside them, top to bottom, then left to right
function open_panels(tiles, layout, open_groups) {
    return tiles
        .filter((tile) => tile.is_group && open_groups[tile.uuid] && layout[tile.uuid])
        .map((group) => {
            const place = layout[group.uuid];

            return { uuid: group.uuid, group, row: clear_row(layout, place.y + place.h), x: place.x };
        })
        .sort((a, b) => a.row - b.row || a.x - b.x);
}

// One tile's place on the grid, `width` × `height` at `x`, `y`, and `w` × `h`
// cells big. It tells the drag where the tile is (use_reorder.js).
const TileSlot = memo(function TileSlot({ list, tile, x, y, width, height, w, h, is_held, is_target, Tile }) {
    const theme = useTheme();
    const { reorder } = use_dashboard();
    const key = tile.uuid;

    const set_view = useCallback((view) => reorder.set_slot_view(list, key, view), [reorder, list, key]);

    // Held over for a moment: letting go drops the moved tile into it
    const target_style = useAnimatedStyle(
        () => ({ transform: [{ scale: withTiming(is_target ? 0.96 : 1, { duration: 200 }) }] }),
        [is_target],
    );

    return (
        <Animated.View layout={SLIDE} style={[styles.slot, { left: x, top: y, width, height }]}>
            <Animated.View style={[styles.fill, target_style]}>
                <View
                    ref={set_view}
                    collapsable={false}
                    style={[styles.fill, is_held && { borderRadius: TILE_RADIUS, backgroundColor: theme.colors.surfaceContainerHigh }]}
                >
                    <View style={[styles.fill, is_held && styles.hidden]}>
                        <Tile tile={tile} place={{ w, h }} />
                    </View>
                </View>

                {is_target ? <View style={[styles.ring, { borderColor: theme.colors.primary }]} /> : null}
            </Animated.View>
        </Animated.View>
    );
});

const styles = StyleSheet.create({
    slot: {
        position: 'absolute',
    },
    fill: {
        flex: 1,
    },
    panel: {
        position: 'absolute',
        left: 0,
    },
    // The held tile's place, empty until it's let go
    hidden: {
        opacity: 0,
    },
    ring: {
        position: 'absolute',
        top: -RING_OFFSET,
        right: -RING_OFFSET,
        bottom: -RING_OFFSET,
        left: -RING_OFFSET,
        borderWidth: 3,
        borderRadius: TILE_RADIUS + RING_OFFSET,
        pointerEvents: 'none',
    },
});
