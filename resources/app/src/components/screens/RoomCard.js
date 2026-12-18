// A room on the Home settings screen, in its colour family: its name, how many
// devices are in it with a few of their icons, and for the home's owners a
// menu to edit or delete it. AddRoomCard is the dashed card that adds one.
// (The website's Pages/Homes/Edit.vue room cards.)
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { IconButton, Menu, Pressable } from '@/components/touchables';
import { MaterialIcons } from '@expo/vector-icons';
import { Text, useTheme } from 'react-native-paper';
import ToneIcon from '@/components/screens/ToneIcon';
import { material } from '@/components/screens/icon_source';
import { pluralize } from '@/components/screens/words';
import { icon_name } from '@/lib/icons';
import { tone } from '@/theme';

// Each room gets a colour family from its uuid, so a room keeps its colour
const ROOM_TONES = ['cyan', 'violet', 'rose', 'green', 'orange', 'blue', 'amber'];

export const room_tone = (room_uuid) =>
    room_uuid ? ROOM_TONES[parseInt(room_uuid.slice(-8), 16) % ROOM_TONES.length] : 'cyan';

// `icons` are the device type icons previewed on it, up to three
export function RoomCard({ room, device_count, icons, can_manage, on_edit, on_delete }) {
    const theme = useTheme();
    const colors = tone(theme, room_tone(room.uuid));
    const [menu_open, set_menu_open] = useState(false);

    // Closes the menu, then does what was picked
    const pick = (action) => () => {
        set_menu_open(false);
        action();
    };

    return (
        <Pressable
            style={({ pressed }) => [styles.card, { backgroundColor: colors.container }, pressed && styles.pressed]}
            disabled={!can_manage}
            accessibilityRole={can_manage ? 'button' : undefined}
            accessibilityLabel={can_manage ? `Edit ${room.name}` : room.name}
            onPress={on_edit}
        >
            <View style={styles.top}>
                <ToneIcon icon="meeting-room" background={colors.solid} color={colors.on_solid} size={44} radius={14} icon_size={22} />

                {can_manage ? (
                    <Menu
                        visible={menu_open}
                        onDismiss={() => set_menu_open(false)}
                        anchorPosition="bottom"
                        anchor={
                            <IconButton
                                icon={material('more-vert')}
                                iconColor={colors.on_container}
                                size={20}
                                style={styles.menu_button}
                                accessibilityLabel={`${room.name} options`}
                                onPress={() => set_menu_open(true)}
                            />
                        }
                    >
                        <Menu.Item leadingIcon={material('edit')} title="Edit" onPress={pick(on_edit)} />
                        <Menu.Item
                            leadingIcon={material('delete')}
                            title="Delete"
                            titleStyle={{ color: theme.colors.error }}
                            onPress={pick(on_delete)}
                        />
                    </Menu>
                ) : null}
            </View>

            <Text variant="titleMedium" numberOfLines={1} style={[styles.name, { color: colors.on_container }]}>
                {room.name}
            </Text>

            <View style={styles.devices}>
                <Text variant="labelMedium" style={[styles.count, { color: colors.on_container }]}>
                    {pluralize(device_count, 'device')}
                </Text>
                {icons.map((icon, index) => (
                    <MaterialIcons key={index} name={icon_name(icon)} size={16} color={colors.on_container} style={styles.device_icon} />
                ))}
            </View>
        </Pressable>
    );
}

// The dashed card that adds a room
export function AddRoomCard({ on_press }) {
    const theme = useTheme();

    return (
        <Pressable
            style={({ pressed }) => [styles.card, styles.add, { borderColor: theme.colors.outlineVariant }, pressed && styles.pressed]}
            accessibilityRole="button"
            onPress={on_press}
        >
            <ToneIcon icon="add" size={44} radius={14} icon_size={24} />
            <Text variant="titleMedium" style={[styles.name, { color: theme.colors.onSurfaceVariant }]}>
                Add a room
            </Text>
        </Pressable>
    );
}

const styles = StyleSheet.create({
    card: {
        width: '48.5%',
        minHeight: 136,
        gap: 6,
        paddingTop: 14,
        paddingBottom: 16,
        paddingLeft: 16,
        paddingRight: 8,
        borderRadius: 24,
    },
    pressed: {
        transform: [{ scale: 0.98 }],
    },
    top: {
        flexDirection: 'row',
        alignItems: 'flex-start',
        justifyContent: 'space-between',
    },
    menu_button: {
        margin: 0,
    },
    name: {
        marginTop: 'auto',
        fontWeight: '700',
    },
    devices: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 6,
    },
    count: {
        opacity: 0.8,
    },
    device_icon: {
        opacity: 0.7,
    },
    add: {
        justifyContent: 'space-between',
        borderWidth: 2,
        borderStyle: 'dashed',
    },
});
