// The tile a device, scene or group is drawn as on the dashboard, `place`
// ({ w, h }) cells big, which is how much of it shows (TileFrame.js). An open
// group stays a tile, and its panel opens under it (OpenGroup), as wide as its
// room's grid.
import { memo } from 'react';
import DeviceTile from '@/components/dashboard/DeviceTile';
import GroupPanel, { panel_content_width } from '@/components/dashboard/GroupPanel';
import GroupTile from '@/components/dashboard/GroupTile';
import SceneTile from '@/components/dashboard/SceneTile';
import { tile_shape } from '@/components/dashboard/TileFrame';
import { group_list } from '@/components/dashboard/sections';
import TileGrid from '@/components/dashboard/TileGrid';
import { use_group_items } from '@/store/groups';

const DashboardTile = memo(function DashboardTile({ tile, place }) {
    const shape = tile_shape(place);

    if (tile.is_group) {
        return <GroupTile group={tile} shape={shape} />;
    }

    if (tile.is_scene) {
        return <SceneTile scene={tile} shape={shape} />;
    }

    return <DeviceTile device={tile} shape={shape} />;
});

export default DashboardTile;

// An open group's panel, `width` wide, with its devices and scenes on a grid
// of their own, where they're moved around but never dropped into each other
export const OpenGroup = memo(function OpenGroup({ group, width }) {
    const items = use_group_items(group.uuid);

    return (
        <GroupPanel group={group} items={items}>
            <TileGrid
                list={group_list(group.uuid)}
                grid={group.uuid}
                tiles={items}
                width={panel_content_width(width)}
                Tile={DashboardTile}
                Panel={OpenGroup}
            />
        </GroupPanel>
    );
});
