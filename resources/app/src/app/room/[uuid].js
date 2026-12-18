// Adds a room, or edits one, together with the devices and scenes in it:
// ticking one that is in another room moves it here (the website's
// Components/Devices/RoomDialog.vue). Opened as /room/new, for the home on
// show, or /room/<uuid>.
import { useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { Stack, router, useLocalSearchParams } from 'expo-router';
import { HelperText, Text, TextInput, useTheme } from 'react-native-paper';
import { Button, IconButton } from '@/components/touchables';
import CheckRow from '@/components/screens/CheckRow';
import EmptyState from '@/components/screens/EmptyState';
import ToneIcon from '@/components/screens/ToneIcon';
import { material } from '@/components/screens/icon_source';
import { error_message, form_errors } from '@/api';
import { tone_of } from '@/lib/devices';
import { icon_name } from '@/lib/icons';
import { use_scenes_in_home } from '@/store/automations';
import { use_catalog } from '@/store/catalog';
import { use_devices_in_home } from '@/store/devices';
import { use_homes, use_rooms_of } from '@/store/homes';
import { notify } from '@/store/notices';

// Names offered for a new room, those the home doesn't have yet
const ROOM_SUGGESTIONS = ['Living Room', 'Bedroom', 'Kitchen', 'Bathroom', 'Office', 'Hallway', 'Kids Room', 'Garage'];

export default function RoomScreen() {
    const { uuid } = useLocalSearchParams();
    const is_new = uuid === 'new';
    const room = use_homes((state) => state.rooms.find((each) => each.uuid === uuid) ?? null);
    const current_home_uuid = use_homes((state) => state.current_uuid);

    // Deleted meanwhile, maybe by someone else
    if (!is_new && !room) {
        return (
            <View style={styles.page}>
                <Stack.Screen options={{ title: 'Room' }} />
                <EmptyState icon="meeting-room" title="It's gone" text="This room was deleted." />
            </View>
        );
    }

    return <RoomForm room={room} home_uuid={room?.home_uuid ?? current_home_uuid} />;
}

// The uuids of those of `items` in the room: none for a new room
const uuids_in = (room, items) => (room ? items.filter((item) => item.room_uuid === room.uuid).map((item) => item.uuid) : []);

// The list with the uuid added, or taken out when it's in it
const toggled = (list, uuid) => (list.includes(uuid) ? list.filter((each) => each !== uuid) : [...list, uuid]);

// The room's name and what's in it, as picked; `room` null for a new one
function RoomForm({ room, home_uuid }) {
    const theme = useTheme();
    const rooms = use_rooms_of(home_uuid);
    const devices = use_devices_in_home(home_uuid);
    const scenes = use_scenes_in_home(home_uuid);
    const type_of = use_catalog((state) => state.type_of);

    const [name, set_name] = useState(room?.name ?? '');
    const [device_uuids, set_device_uuids] = useState(() => uuids_in(room, devices));
    const [scene_uuids, set_scene_uuids] = useState(() => uuids_in(room, scenes));

    // What the server refused, by field
    const [errors, set_errors] = useState({});
    const [saving, set_saving] = useState(false);

    const taken = rooms.map((each) => each.name.toLowerCase());
    const suggestions = room ? [] : ROOM_SUGGESTIONS.filter((suggestion) => !taken.includes(suggestion.toLowerCase()));

    // Where a device or a scene is now, and whether it moves here: `ticked` is the list it's ticked in
    const place_caption = (item, ticked) => {
        if (item.room_uuid === null) {
            return 'Not in a room';
        }

        if (item.room_uuid === room?.uuid) {
            return '';
        }

        const room_name = rooms.find((each) => each.uuid === item.room_uuid)?.name;

        return ticked.includes(item.uuid) ? `Moves here from ${room_name}` : `In ${room_name}`;
    };

    const save = async () => {
        set_saving(true);

        try {
            const saved = await use_homes.getState().save_room({
                home_uuid,
                room_uuid: room?.uuid ?? null,
                name,
                devices: device_uuids,
                scenes: scene_uuids,
            });

            notify(room ? 'Room saved.' : `${saved.name} added.`, 'positive');
            router.back();
        } catch (error) {
            const refused = form_errors(error);

            set_errors(refused);

            if (!Object.keys(refused).length) {
                notify(error_message(error, "Couldn't save the room. Try again."), 'negative');
            }
        } finally {
            set_saving(false);
        }
    };

    const muted = { color: theme.colors.onSurfaceVariant };

    return (
        <>
            <Stack.Screen
                options={{
                    title: room ? 'Edit room' : 'Add a room',
                    headerLeft: () => <IconButton icon={material('close')} accessibilityLabel="Close" onPress={() => router.back()} />,
                    headerRight: () => (
                        <Button mode="contained" compact loading={saving} disabled={saving} onPress={save}>
                            {room ? 'Save' : 'Add'}
                        </Button>
                    ),
                }}
            />

            <ScrollView contentContainerStyle={styles.page} keyboardShouldPersistTaps="handled">
                <View>
                    <TextInput
                        mode="outlined"
                        label="Room name"
                        value={name}
                        error={Boolean(errors.name)}
                        autoFocus={!room}
                        left={<TextInput.Icon icon={material('meeting-room')} />}
                        onChangeText={set_name}
                    />
                    {errors.name ? <HelperText type="error">{errors.name}</HelperText> : null}
                </View>

                {suggestions.length ? (
                    <View style={styles.suggestions}>
                        {suggestions.map((suggestion) => (
                            <Button key={suggestion} mode="outlined" compact onPress={() => set_name(suggestion)}>
                                {suggestion}
                            </Button>
                        ))}
                    </View>
                ) : null}

                <View>
                    <Text variant="titleSmall" style={[styles.heading, muted]}>
                        Devices in this room
                    </Text>

                    {devices.length ? (
                        devices.map((device) => {
                            const type = type_of(device);

                            return (
                                <CheckRow
                                    key={device.uuid}
                                    icon={<ToneIcon icon={icon_name(type.icon)} tone={tone_of(device, type)} />}
                                    title={device.name}
                                    caption={place_caption(device, device_uuids)}
                                    checked={device_uuids.includes(device.uuid)}
                                    on_toggle={() => set_device_uuids(toggled(device_uuids, device.uuid))}
                                />
                            );
                        })
                    ) : (
                        <Text variant="bodyMedium" style={[styles.heading, muted]}>
                            There are no devices in this home yet.
                        </Text>
                    )}

                    {errors.devices ? <HelperText type="error">{errors.devices}</HelperText> : null}
                </View>

                {scenes.length ? (
                    <View>
                        <Text variant="titleSmall" style={[styles.heading, muted]}>
                            Scenes in this room
                        </Text>

                        {scenes.map((scene) => (
                            <CheckRow
                                key={scene.uuid}
                                icon={<ToneIcon icon="auto-awesome" tone="amber" />}
                                title={scene.name}
                                caption={place_caption(scene, scene_uuids)}
                                checked={scene_uuids.includes(scene.uuid)}
                                on_toggle={() => set_scene_uuids(toggled(scene_uuids, scene.uuid))}
                            />
                        ))}

                        {errors.scenes ? <HelperText type="error">{errors.scenes}</HelperText> : null}
                    </View>
                ) : null}
            </ScrollView>
        </>
    );
}

const styles = StyleSheet.create({
    page: {
        gap: 24,
        padding: 16,
        paddingBottom: 32,
    },
    suggestions: {
        flexDirection: 'row',
        flexWrap: 'wrap',
        gap: 8,
        marginTop: -12,
    },
    heading: {
        marginBottom: 8,
        marginLeft: 8,
    },
});
