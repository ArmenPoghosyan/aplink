// An open group on the dashboard, as wide as the room's grid and under the
// group's tile (the website's Components/Groups/GroupPanel.vue): its name and
// what's in it, which the dashboard puts in `children`. Its header switches
// its devices on and off together, has its menu for those who arrange the
// home, and closes it. The group itself is moved by its tile.
import { StyleSheet, useWindowDimensions, View } from 'react-native';
import { Text, useTheme } from 'react-native-paper';
import { IconButton } from '@/components/touchables';
import { use_dashboard } from '@/components/dashboard/DashboardContext';
import GroupMenu from '@/components/dashboard/GroupMenu';
import { PHONE_WIDTH, TILE_RADIUS } from '@/components/dashboard/grid';
import { material } from '@/components/dashboard/material';
import SwitchAll from '@/components/dashboard/SwitchAll';
import ToneIcon from '@/components/dashboard/ToneIcon';

// The panel's margin around what's in it, and its outline
const PADDING = 12;
const BORDER = 1;

// How wide what's in a panel `width` wide is: without its margin and outline at either side
export const panel_content_width = (width) => width - 2 * (PADDING + BORDER);

export default function GroupPanel({ group, items, children }) {
    const theme = useTheme();
    const is_phone = useWindowDimensions().width < PHONE_WIDTH;
    const { can_manage, toggle_group } = use_dashboard();

    const devices = items.filter((item) => !item.is_scene);

    return (
        <View style={[styles.panel, { backgroundColor: theme.colors.surfaceContainerLow, borderColor: theme.colors.outlineVariant }]}>
            <View style={styles.header}>
                <View style={styles.title}>
                    <ToneIcon icon="folder-open" tone="violet" size={36} />
                    <Text variant="titleMedium" numberOfLines={1} style={styles.name}>
                        {group.name}
                    </Text>
                </View>

                {is_phone ? null : <SwitchAll devices={devices} />}
                {can_manage ? <GroupMenu group={group} /> : null}
                <IconButton
                    icon={material('expand-less')}
                    accessibilityLabel={`Close ${group.name}`}
                    style={styles.close}
                    onPress={() => toggle_group(group.uuid)}
                />
            </View>

            {/* On phones, under the name */}
            {is_phone ? <SwitchAll devices={devices} style={styles.switch_all} /> : null}

            {items.length ? (
                children
            ) : (
                <View style={[styles.empty, { borderColor: theme.colors.outlineVariant }]}>
                    <Text variant="bodyMedium" style={[styles.empty_text, { color: theme.colors.onSurfaceVariant }]}>
                        Nothing in it yet.
                        {can_manage ? ' Drop a device or a scene on it, or edit it, to add some.' : ''}
                    </Text>
                </View>
            )}
        </View>
    );
}

const styles = StyleSheet.create({
    panel: {
        paddingTop: 8,
        paddingHorizontal: PADDING,
        paddingBottom: PADDING,
        borderWidth: BORDER,
        borderRadius: TILE_RADIUS,
    },
    header: {
        flexDirection: 'row',
        alignItems: 'center',
        minHeight: 48,
        marginBottom: 8,
    },
    title: {
        flex: 1,
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        minHeight: 48,
        paddingLeft: 4,
    },
    name: {
        flexShrink: 1,
    },
    close: {
        margin: 0,
    },
    switch_all: {
        marginBottom: 8,
    },
    empty: {
        padding: 20,
        borderWidth: 1,
        borderStyle: 'dashed',
        borderRadius: TILE_RADIUS,
    },
    empty_text: {
        textAlign: 'center',
    },
});
