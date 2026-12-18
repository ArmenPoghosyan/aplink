// A group as a tile among the devices on the dashboard (the website's
// Components/Groups/GroupTile.vue): its name, how many of its devices are on,
// and what's in it. Tapping it opens its panel under it, and closes it again.
// Holding it still picks it up to move it, for those who arrange the home.
import { memo } from 'react';
import { useTheme } from 'react-native-paper';
import CornerButton from '@/components/dashboard/CornerButton';
import { use_dashboard } from '@/components/dashboard/DashboardContext';
import TileFrame from '@/components/dashboard/TileFrame';
import { use_tile_gestures } from '@/components/dashboard/use_tile_gestures';
import { is_on, mix } from '@/lib/devices';
import { use_catalog } from '@/store/catalog';
import { use_group_items } from '@/store/groups';
import { tone } from '@/theme';

const count_text = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

// { caption, on_count }: e.g. "2 on · 3 devices · 1 scene", and how many of its devices are on
function group_summary(items, abilities) {
    const devices = items.filter((item) => !item.is_scene);
    const scene_count = items.length - devices.length;
    const on_count = devices.filter((device) => device.is_online && is_on(device, abilities)).length;

    if (!items.length) {
        return { caption: 'Empty', on_count };
    }

    const caption = [
        on_count ? `${on_count} on` : null,
        devices.length ? count_text(devices.length, 'device') : null,
        scene_count ? count_text(scene_count, 'scene') : null,
    ]
        .filter(Boolean)
        .join(' · ');

    return { caption, on_count };
}

function GroupTile({ group, shape }) {
    const theme = useTheme();
    const violet = tone(theme, 'violet');
    const abilities = use_catalog((state) => state.abilities);
    const items = use_group_items(group.uuid);
    const { open_groups, toggle_group } = use_dashboard();
    const open = Boolean(open_groups[group.uuid]);

    const { caption, on_count } = group_summary(items, abilities);

    const { gesture, pressed_style } = use_tile_gestures({ on_tap: () => toggle_group(group.uuid) });

    // Some of its devices are on: tinted like a device that's on
    return (
        <TileFrame
            shape={shape}
            gesture={gesture}
            pressed_style={pressed_style}
            label={`${open ? 'Close' : 'Open'} ${group.name}`}
            background={on_count ? mix(violet.container, theme.colors.tile, 0.45) : theme.colors.tile}
            color={on_count ? violet.on_container : theme.colors.onSurface}
            icon="folder"
            icon_color={violet.solid}
            name={group.name}
            caption={caption}
            corner={<CornerButton icon={open ? 'expand-less' : 'expand-more'} />}
        />
    );
}

export default memo(GroupTile);
