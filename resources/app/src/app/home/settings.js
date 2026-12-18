// The settings of the home on show (the website's Pages/Homes/Edit.vue): its
// name, its time zone and location, which the automations go by, and its
// rooms. Its owners change them; everyone else sees them. Another home is
// created on the website, and so is a time zone picked from the full list.
import { useEffect, useMemo, useState } from 'react';
import { Platform, ScrollView, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { HelperText, Text, TextInput, useTheme } from 'react-native-paper';
import { Button } from '@/components/touchables';
import ConfirmDialog from '@/components/screens/ConfirmDialog';
import { AddRoomCard, RoomCard } from '@/components/screens/RoomCard';
import SectionCard from '@/components/screens/SectionCard';
import { material } from '@/components/screens/icon_source';
import { pluralize } from '@/components/screens/words';
import { error_message, form_errors } from '@/api';
import { SERVER } from '@/config';
import { use_catalog } from '@/store/catalog';
import { use_devices_in_home } from '@/store/devices';
import { use_current_home, use_homes, use_rooms_of } from '@/store/homes';
import { notify } from '@/store/notices';

// A keyboard for numbers that can be negative: iOS's number pad has no minus
const SIGNED_NUMBER_KEYBOARD = Platform.select({ ios: 'numbers-and-punctuation', default: 'numeric' });

export default function HomeSettingsScreen() {
    const home = use_current_home();

    if (!home) {
        return null;
    }

    return (
        <ScrollView contentContainerStyle={styles.page} keyboardShouldPersistTaps="handled">
            <SectionCard title="Home" description="The name everyone in this home sees." icon="home" tone="cyan">
                {home.can_manage ? <HomeName home={home} /> : <Text variant="bodyLarge">{home.name}</Text>}
            </SectionCard>

            <SectionCard
                title="Time and place"
                description="The automations go by the home's time of day, and by the sunrise and sunset where it is."
                icon="schedule"
                tone="orange"
            >
                {home.can_manage ? <TimeAndPlace home={home} /> : <TimeAndPlaceText home={home} />}
            </SectionCard>

            <SectionCard
                title="Rooms"
                description="Group devices by room. A device is in one room at a time."
                icon="meeting-room"
                tone="violet"
            >
                <Rooms home={home} />
            </SectionCard>

            <SectionCard
                title="Other homes"
                description="Keep the devices of another place apart, like a country house or an office."
                icon="add-home"
                tone="rose"
            >
                <Button
                    mode="contained-tonal"
                    icon={material('open-in-new')}
                    style={styles.start}
                    onPress={() => WebBrowser.openBrowserAsync(`${SERVER}/homes/create`)}
                >
                    Create another home on the website
                </Button>
            </SectionCard>
        </ScrollView>
    );
}

// Saves changes to the home and tells the user how it went. Resolves to whether it worked.
async function save_home(home, changes, done_message) {
    try {
        await use_homes.getState().update(home.uuid, changes);
        notify(done_message, 'positive');

        return true;
    } catch (error) {
        notify(Object.values(form_errors(error))[0] ?? error_message(error, "Couldn't save it. Try again."), 'negative');

        return false;
    }
}

// The home's name as typed, saved on request
function HomeName({ home }) {
    const [name, set_name] = useState(home.name);
    const [error, set_error] = useState('');
    const [saving, set_saving] = useState(false);

    // The saved name, also when it's changed elsewhere
    useEffect(() => set_name(home.name), [home.name]);

    const can_save = name.trim() !== home.name && !saving;

    const save = async () => {
        if (!can_save) {
            return;
        }

        set_saving(true);

        try {
            await use_homes.getState().update(home.uuid, { name });
            set_error('');
            notify('Home renamed.', 'positive');
        } catch (error) {
            set_error(form_errors(error).name ?? error_message(error, "Couldn't rename it. Try again."));
        } finally {
            set_saving(false);
        }
    };

    return (
        <View>
            <TextInput mode="outlined" label="Home name" value={name} error={Boolean(error)} onChangeText={set_name} onSubmitEditing={save} />
            {error ? <HelperText type="error">{error}</HelperText> : null}
            <Button
                mode="contained"
                style={[styles.start, styles.below]}
                disabled={!can_save}
                loading={saving}
                onPress={save}
            >
                Save
            </Button>
        </View>
    );
}

// The phone's time zone, e.g. "Asia/Yerevan", or null when its JavaScript engine can't tell
function phone_timezone() {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone ?? null;
    } catch {
        return null;
    }
}

// A time zone as people read it, e.g. "America/New York"
const timezone_text = (timezone) => timezone?.replace(/_/g, ' ') ?? '';

// The time zone, which can be set to the phone's (the full list is on the
// website), and the location as typed, saved on request
function TimeAndPlace({ home }) {
    const theme = useTheme();
    const phone_zone = useMemo(phone_timezone, []);

    return (
        <View style={styles.fields}>
            <View>
                <Text variant="labelLarge" style={{ color: theme.colors.onSurfaceVariant }}>
                    Time zone
                </Text>
                <Text variant="bodyLarge">{timezone_text(home.timezone)}</Text>

                <View style={styles.buttons}>
                    {phone_zone && phone_zone !== home.timezone ? (
                        <Button mode="contained-tonal" onPress={() => save_home(home, { timezone: phone_zone }, 'Time zone saved.')}>
                            Use {timezone_text(phone_zone)}
                        </Button>
                    ) : null}
                    <Button
                        icon={material('open-in-new')}
                        onPress={() => WebBrowser.openBrowserAsync(`${SERVER}/homes/${home.uuid}/edit`)}
                    >
                        Pick another on the website
                    </Button>
                </View>
            </View>

            <Location home={home} />
        </View>
    );
}

// The home's latitude and longitude as typed: both, or neither to clear them
function Location({ home }) {
    const [latitude, set_latitude] = useState(String(home.latitude ?? ''));
    const [longitude, set_longitude] = useState(String(home.longitude ?? ''));
    const [saving, set_saving] = useState(false);

    // The saved location, also when it's changed elsewhere
    useEffect(() => {
        set_latitude(String(home.latitude ?? ''));
        set_longitude(String(home.longitude ?? ''));
    }, [home.latitude, home.longitude]);

    const changed = latitude.trim() !== String(home.latitude ?? '') || longitude.trim() !== String(home.longitude ?? '');

    // An empty field clears it; the server checks the numbers
    const save = async () => {
        set_saving(true);
        await save_home(
            home,
            { latitude: latitude.trim() || null, longitude: longitude.trim() || null },
            'Location saved.',
        );
        set_saving(false);
    };

    return (
        <View>
            <View style={styles.location}>
                <TextInput
                    mode="outlined"
                    label="Latitude"
                    value={latitude}
                    keyboardType={SIGNED_NUMBER_KEYBOARD}
                    style={styles.coordinate}
                    onChangeText={set_latitude}
                />
                <TextInput
                    mode="outlined"
                    label="Longitude"
                    value={longitude}
                    keyboardType={SIGNED_NUMBER_KEYBOARD}
                    style={styles.coordinate}
                    onChangeText={set_longitude}
                />
            </View>
            <Button mode="contained" style={[styles.start, styles.below]} disabled={!changed || saving} loading={saving} onPress={save}>
                Save
            </Button>
        </View>
    );
}

// The time zone and location, for those who can't change them
function TimeAndPlaceText({ home }) {
    const place = home.latitude !== null ? ` · ${home.latitude}, ${home.longitude}` : '';

    return (
        <Text variant="bodyLarge">
            {timezone_text(home.timezone)}
            {place}
        </Text>
    );
}

// The home's rooms, two to a row, each with its devices counted; the owners
// add, edit and delete them
function Rooms({ home }) {
    const theme = useTheme();
    const rooms = use_rooms_of(home.uuid);
    const devices = use_devices_in_home(home.uuid);
    const type_of = use_catalog((state) => state.type_of);

    // The room being asked about deleting
    const [deleting, set_deleting] = useState(null);

    const devices_in = (room) => devices.filter((device) => device.room_uuid === room.uuid);
    const without_room = devices.filter((device) => device.room_uuid === null).length;

    const delete_room = async (room) => {
        try {
            await use_homes.getState().delete_room(room);
            notify(`${room.name} deleted.`);
        } catch {
            notify(`Couldn't delete ${room.name}. Try again.`, 'negative');
        }
    };

    return (
        <View>
            <View style={styles.room_grid}>
                {rooms.map((room) => (
                    <RoomCard
                        key={room.uuid}
                        room={room}
                        device_count={devices_in(room).length}
                        icons={devices_in(room).slice(0, 3).map((device) => type_of(device).icon)}
                        can_manage={home.can_manage}
                        on_edit={() => router.push(`/room/${room.uuid}`)}
                        on_delete={() => set_deleting(room)}
                    />
                ))}

                {home.can_manage ? <AddRoomCard on_press={() => router.push('/room/new')} /> : null}
            </View>

            {!rooms.length && !home.can_manage ? (
                <Text variant="bodyMedium" style={{ color: theme.colors.onSurfaceVariant }}>
                    No rooms yet.
                </Text>
            ) : null}

            {rooms.length && without_room ? (
                <Text variant="bodyMedium" style={[styles.below, { color: theme.colors.onSurfaceVariant }]}>
                    {pluralize(without_room, 'device')} not in a room yet.
                </Text>
            ) : null}

            <ConfirmDialog
                visible={Boolean(deleting)}
                title={`Delete ${deleting?.name}?`}
                message="Its devices stay in your home, they just won't be in a room."
                confirm_label="Delete room"
                danger
                on_confirm={() => delete_room(deleting)}
                on_dismiss={() => set_deleting(null)}
            />
        </View>
    );
}

const styles = StyleSheet.create({
    page: {
        gap: 16,
        padding: 16,
        paddingBottom: 32,
    },
    start: {
        alignSelf: 'flex-start',
    },
    below: {
        marginTop: 12,
    },
    fields: {
        gap: 24,
    },
    buttons: {
        flexDirection: 'row',
        flexWrap: 'wrap',
        gap: 8,
        marginTop: 8,
    },
    location: {
        flexDirection: 'row',
        gap: 12,
    },
    coordinate: {
        flex: 1,
    },
    room_grid: {
        flexDirection: 'row',
        flexWrap: 'wrap',
        justifyContent: 'space-between',
        rowGap: 12,
    },
});
