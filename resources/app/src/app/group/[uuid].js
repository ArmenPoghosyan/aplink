// Makes or edits a group on the dashboard (the website's
// Components/Groups/GroupDialog.vue): its name, and which of its room's
// devices and scenes are in it. Ticking one that is in another group moves it
// here. /group/new makes one in the room `room_uuid` (none without it), with
// the devices and scenes in `items` (uuids, comma-separated) ticked: the two
// tiles dropped into each other on the dashboard. An existing group can also
// be moved to another room with what's in it, or deleted (the website's
// Components/Groups/GroupMenu.vue).
import { useMemo, useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { Divider, HelperText, Portal, Text, TextInput, useTheme } from 'react-native-paper';
import { Button, List } from '@/components/touchables';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { error_message, form_errors } from '@/api';
import DeleteGroupDialog from '@/components/dashboard/DeleteGroupDialog';
import GroupItemRow from '@/components/dashboard/GroupItemRow';
import { material } from '@/components/dashboard/material';
import MoveGroupDialog from '@/components/dashboard/MoveGroupDialog';
import { tone_of } from '@/lib/devices';
import { icon_name } from '@/lib/icons';
import { use_automations, use_scenes_in_home } from '@/store/automations';
import { use_catalog } from '@/store/catalog';
import { use_devices, use_devices_in_home } from '@/store/devices';
import { items_of, use_groups } from '@/store/groups';
import { use_current_home, use_rooms_of } from '@/store/homes';
import { notify } from '@/store/notices';

export default function GroupScreen() {
    const theme = useTheme();
    const params = useLocalSearchParams();
    const is_new = params.uuid === 'new';
    const group = use_groups((state) => state.groups.find((each) => each.uuid === params.uuid) ?? null);
    const home = use_current_home();

    // Deleted, here or elsewhere
    if (!is_new && !group) {
        return (
            <View style={styles.gone}>
                <Stack.Screen options={{ title: 'Group' }} />
                <Text variant="bodyLarge" style={{ color: theme.colors.onSurfaceVariant }}>
                    This group is gone.
                </Text>
            </View>
        );
    }

    if (!home && !group) {
        return null;
    }

    return is_new ? (
        <GroupForm
            group={null}
            home_uuid={home.uuid}
            room_uuid={params.room_uuid || null}
            first_items={String(params.items ?? '').split(',').filter(Boolean)}
        />
    ) : (
        <GroupForm
            group={group}
            home_uuid={group.home_uuid}
            room_uuid={group.room_uuid}
            first_items={items_of(group.uuid, use_devices.getState().devices, use_automations.getState().automations).map((item) => item.uuid)}
        />
    );
}

// The form: `group` null for a new one, shown in the room `room_uuid` (null
// for none), with `first_items` ticked when it opens
function GroupForm({ group, home_uuid, room_uuid, first_items }) {
    const theme = useTheme();
    const insets = useSafeAreaInsets();
    const rooms = use_rooms_of(home_uuid);
    const devices = use_devices_in_home(home_uuid);
    const scenes = use_scenes_in_home(home_uuid);
    const groups = use_groups((state) => state.groups);
    const type_of = use_catalog((state) => state.type_of);

    const [name, set_name] = useState(group?.name ?? '');
    const [items, set_items] = useState(first_items);

    // What the server refused, by field
    const [errors, set_errors] = useState({});
    const [saving, set_saving] = useState(false);

    // The dialog open: 'move', 'delete' or null
    const [dialog, set_dialog] = useState(null);

    // In the room, or in none when that's what the room is. A room deleted
    // elsewhere counts as none.
    const { room_devices, room_scenes } = useMemo(() => {
        const room_uuids = new Set(rooms.map((room) => room.uuid));
        const in_room = (item) => (room_uuid ? item.room_uuid === room_uuid : !room_uuids.has(item.room_uuid));

        return { room_devices: devices.filter(in_room), room_scenes: scenes.filter(in_room) };
    }, [rooms, devices, scenes, room_uuid]);

    const toggle = (uuid) =>
        set_items((ticked) => (ticked.includes(uuid) ? ticked.filter((each) => each !== uuid) : [...ticked, uuid]));

    // Whether it's in another group now, and whether it moves here
    const caption_of = (item) => {
        const other =
            item.group_uuid && item.group_uuid !== group?.uuid ? groups.find((each) => each.uuid === item.group_uuid) : null;

        if (!other) {
            return '';
        }

        return items.includes(item.uuid) ? `Moves here from ${other.name}` : `In ${other.name}`;
    };

    const save = async () => {
        set_saving(true);

        try {
            if (group) {
                await use_groups.getState().update(group.uuid, { name, items });
                notify('Group saved.', 'positive');
            } else {
                await use_groups.getState().create({ home_uuid, room_uuid, name, items });
                notify(`${name} made.`, 'positive');
            }

            router.back();
        } catch (error) {
            const field_errors = form_errors(error);

            set_errors(field_errors);

            if (!Object.keys(field_errors).length) {
                notify(error_message(error, "Couldn't save the group. Try again."), 'negative');
            }
        } finally {
            set_saving(false);
        }
    };

    return (
        // Its dialogs open inside this screen, which is above the others
        <Portal.Host>
            <Stack.Screen options={{ title: group ? 'Edit group' : 'New group' }} />

            <KeyboardAvoidingView style={styles.screen} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
                <ScrollView
                    contentContainerStyle={styles.page}
                    keyboardShouldPersistTaps="handled"
                    keyboardDismissMode="on-drag"
                >
                    <TextInput
                        mode="outlined"
                        label="Group name"
                        placeholder="e.g. Ceiling lights"
                        value={name}
                        autoFocus={!group}
                        error={Boolean(errors.name)}
                        left={<TextInput.Icon icon={material('folder')} />}
                        onChangeText={set_name}
                    />
                    <HelperText type="error" visible={Boolean(errors.name)}>
                        {errors.name}
                    </HelperText>

                    <Text variant="titleSmall" style={[styles.label, { color: theme.colors.onSurfaceVariant }]}>
                        In this group
                    </Text>

                    {room_devices.map((device) => (
                        <GroupItemRow
                            key={device.uuid}
                            icon={icon_name(type_of(device).icon)}
                            tone={tone_of(device, type_of(device))}
                            name={device.name}
                            caption={caption_of(device)}
                            checked={items.includes(device.uuid)}
                            on_toggle={() => toggle(device.uuid)}
                        />
                    ))}

                    {room_scenes.map((scene) => (
                        <GroupItemRow
                            key={scene.uuid}
                            icon="auto-awesome"
                            tone="amber"
                            name={scene.name}
                            caption={caption_of(scene)}
                            checked={items.includes(scene.uuid)}
                            on_toggle={() => toggle(scene.uuid)}
                        />
                    ))}

                    {errors.items ? <HelperText type="error">{errors.items}</HelperText> : null}

                    {group ? (
                        <View style={styles.actions}>
                            <Divider style={styles.divider} />

                            {rooms.length ? (
                                <List.Item
                                    title="Move to a room"
                                    left={(props) => <List.Icon {...props} icon={material('meeting-room')} />}
                                    onPress={() => set_dialog('move')}
                                />
                            ) : null}
                            <List.Item
                                title="Delete group"
                                titleStyle={{ color: theme.colors.error }}
                                left={(props) => <List.Icon {...props} icon={material('delete')} color={theme.colors.error} />}
                                onPress={() => set_dialog('delete')}
                            />
                        </View>
                    ) : null}
                </ScrollView>

                <View
                    style={[
                        styles.footer,
                        { paddingBottom: insets.bottom + 12, backgroundColor: theme.colors.surface, borderTopColor: theme.colors.outlineVariant },
                    ]}
                >
                    <Button mode="contained" loading={saving} disabled={!items.length || saving} onPress={save}>
                        {group ? 'Save' : 'Make'}
                    </Button>
                </View>
            </KeyboardAvoidingView>

            {group ? (
                <>
                    <MoveGroupDialog group={dialog === 'move' ? group : null} rooms={rooms} on_dismiss={() => set_dialog(null)} />
                    <DeleteGroupDialog
                        group={dialog === 'delete' ? group : null}
                        on_dismiss={() => set_dialog(null)}
                        on_deleted={() => router.back()}
                    />
                </>
            ) : null}
        </Portal.Host>
    );
}

const styles = StyleSheet.create({
    gone: {
        flex: 1,
        alignItems: 'center',
        justifyContent: 'center',
        padding: 32,
    },
    screen: {
        flex: 1,
    },
    page: {
        padding: 16,
        paddingBottom: 24,
    },
    label: {
        marginTop: 8,
        marginBottom: 4,
        marginLeft: 4,
    },
    actions: {
        marginTop: 16,
    },
    divider: {
        marginBottom: 8,
    },
    footer: {
        paddingTop: 12,
        paddingHorizontal: 16,
        borderTopWidth: StyleSheet.hairlineWidth,
    },
});
