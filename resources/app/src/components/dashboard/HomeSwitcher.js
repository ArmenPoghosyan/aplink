// The home on show, by name in the header, for those with more than one home
// (the website's Components/Homes/HomeSwitcher.vue). It opens the list of
// homes in a sheet from the bottom.
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { Divider, Modal, Portal, Text, useTheme } from 'react-native-paper';
import { List, TouchableRipple } from '@/components/touchables';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { MaterialIcons } from '@expo/vector-icons';
import { material } from '@/components/dashboard/material';
import { SERVER } from '@/config';
import { use_devices } from '@/store/devices';
import { use_current_home, use_homes } from '@/store/homes';

export default function HomeSwitcher() {
    const theme = useTheme();
    const insets = useSafeAreaInsets();
    const home = use_current_home();
    const [open, set_open] = useState(false);

    const close = () => set_open(false);

    if (!home) {
        return null;
    }

    return (
        <>
            <TouchableRipple
                borderless
                style={styles.button}
                accessibilityRole="button"
                accessibilityLabel={`Switch home, now ${home.name}`}
                onPress={() => set_open(true)}
            >
                <View style={styles.button_content}>
                    <Text variant="titleLarge" numberOfLines={1} style={styles.name}>
                        {home.name}
                    </Text>
                    <MaterialIcons name="expand-more" size={24} color={theme.colors.onSurface} />
                </View>
            </TouchableRipple>

            <Portal>
                <Modal
                    visible={open}
                    onDismiss={close}
                    style={styles.sheet_place}
                    contentContainerStyle={[
                        styles.sheet,
                        { backgroundColor: theme.colors.surfaceContainerLow, paddingBottom: insets.bottom + 8 },
                    ]}
                >
                    <View style={[styles.handle, { backgroundColor: theme.colors.outlineVariant }]} />
                    <HomeList on_done={close} />
                </Modal>
            </Portal>
        </>
    );
}

// The user's homes to switch between, then adding a home and the settings of
// the one on show (the website's Components/Homes/HomeList.vue)
function HomeList({ on_done }) {
    const theme = useTheme();
    const homes = use_homes((state) => state.homes);
    const rooms = use_homes((state) => state.rooms);
    const current_uuid = use_homes((state) => state.current_uuid);
    const devices = use_devices((state) => state.devices);

    const pick = (uuid) => {
        use_homes.getState().set_current(uuid);
        on_done();
    };

    // The sheet closes first
    const then = (action) => () => {
        on_done();
        action();
    };

    return (
        <View>
            <List.Subheader>YOUR HOMES</List.Subheader>

            {homes.map((home) => {
                const is_current = home.uuid === current_uuid;

                return (
                    <List.Item
                        key={home.uuid}
                        title={home.name}
                        titleStyle={[styles.home_name, is_current && { color: theme.colors.primary }]}
                        description={home_summary(home, rooms, devices)}
                        left={(props) => <List.Icon {...props} icon={material('home')} />}
                        right={(props) => (is_current ? <List.Icon {...props} icon={material('check')} color={theme.colors.primary} /> : null)}
                        onPress={() => pick(home.uuid)}
                    />
                );
            })}

            <Divider style={styles.divider} />

            <List.Item
                title="Add a home"
                left={(props) => <List.Icon {...props} icon={material('add-home')} />}
                onPress={then(() => WebBrowser.openBrowserAsync(`${SERVER}/homes/create`))}
            />
            <List.Item
                title="Home settings"
                left={(props) => <List.Icon {...props} icon={material('tune')} />}
                onPress={then(() => router.push('/home/settings'))}
            />
        </View>
    );
}

const pluralize = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

// A home in a line, e.g. "3 rooms · 12 devices · 1 offline" (the website's composables/use_homes.js)
function home_summary(home, rooms, devices) {
    const home_devices = devices.filter((device) => device.home_uuid === home.uuid);
    const offline = home_devices.filter((device) => !device.is_online).length;

    return [
        pluralize(rooms.filter((room) => room.home_uuid === home.uuid).length, 'room'),
        pluralize(home_devices.length, 'device'),
        offline ? `${offline} offline` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

const styles = StyleSheet.create({
    button: {
        borderRadius: 22,
    },
    button_content: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 2,
        height: 44,
        paddingLeft: 12,
        paddingRight: 8,
    },
    name: {
        flexShrink: 1,
    },
    // The sheet sits at the bottom of the screen, under the phone's own bar
    sheet_place: {
        justifyContent: 'flex-end',
        marginBottom: 0,
    },
    sheet: {
        borderTopLeftRadius: 28,
        borderTopRightRadius: 28,
    },
    handle: {
        alignSelf: 'center',
        width: 32,
        height: 4,
        marginTop: 12,
        marginBottom: 4,
        borderRadius: 2,
    },
    home_name: {
        fontWeight: '700',
    },
    divider: {
        marginVertical: 8,
    },
});
