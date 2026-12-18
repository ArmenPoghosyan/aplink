// Everything else: the user's homes, to switch the one on show, its settings
// and the boards, then the signed-in account, the website and signing out.
// (The website's Components/Homes/HomeList.vue and Components/UserMenu.vue.)
import { useMemo, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { Avatar, Text, useTheme } from 'react-native-paper';
import { List } from '@/components/touchables';
import ConfirmDialog from '@/components/screens/ConfirmDialog';
import { material } from '@/components/screens/icon_source';
import { card_background } from '@/components/screens/surfaces';
import { in_a_line, pluralize } from '@/components/screens/words';
import { SERVER } from '@/config';
import { use_app } from '@/store/app';
import { use_devices } from '@/store/devices';
import { use_homes } from '@/store/homes';

const open_website = (path = '') => WebBrowser.openBrowserAsync(`${SERVER}${path}`);

export default function MoreScreen() {
    const [signing_out, set_signing_out] = useState(false);

    return (
        <ScrollView contentContainerStyle={styles.page}>
            <HomeList />

            <Card>
                <List.Item
                    title="Home settings"
                    description="Its name, time and place, and rooms"
                    left={(props) => <List.Icon {...props} icon={material('tune')} />}
                    right={(props) => <List.Icon {...props} icon={material('chevron-right')} />}
                    onPress={() => router.push('/home/settings')}
                />
                <List.Item
                    title="Boards"
                    description="Which are online, and their devices"
                    left={(props) => <List.Icon {...props} icon={material('developer-board')} />}
                    right={(props) => <List.Icon {...props} icon={material('chevron-right')} />}
                    onPress={() => router.push('/boards')}
                />
            </Card>

            <Card>
                <Account />
                <List.Item
                    title="Open the website"
                    description="Build automations and scenes, add homes"
                    left={(props) => <List.Icon {...props} icon={material('open-in-new')} />}
                    onPress={() => open_website()}
                />
                <List.Item
                    title="Sign out"
                    left={(props) => <List.Icon {...props} icon={material('logout')} />}
                    onPress={() => set_signing_out(true)}
                />
            </Card>

            <ConfirmDialog
                visible={signing_out}
                title="Sign out?"
                message="The app forgets your homes on this phone until you sign in again."
                confirm_label="Sign out"
                on_confirm={() => use_app.getState().sign_out()}
                on_dismiss={() => set_signing_out(false)}
            />
        </ScrollView>
    );
}

// A rounded container of list items
function Card({ children }) {
    const theme = useTheme();

    return <View style={[styles.card, { backgroundColor: card_background(theme) }]}>{children}</View>;
}

// The user's homes, each with a line about it; picking one shows it in the
// other tabs. Then adding a home, on the website.
function HomeList() {
    const theme = useTheme();
    const homes = use_homes((state) => state.homes);
    const current_uuid = use_homes((state) => state.current_uuid);
    const summaries = use_home_summaries();

    return (
        <Card>
            <List.Subheader>Your homes</List.Subheader>

            {homes.map((home) => {
                const is_current = home.uuid === current_uuid;

                return (
                    <List.Item
                        key={home.uuid}
                        title={home.name}
                        titleStyle={is_current ? { color: theme.colors.primary, fontWeight: '500' } : null}
                        description={summaries.get(home.uuid)}
                        left={(props) => <List.Icon {...props} icon={material('home')} />}
                        right={(props) =>
                            is_current ? <List.Icon {...props} color={theme.colors.primary} icon={material('check')} /> : null
                        }
                        accessibilityState={{ selected: is_current }}
                        onPress={() => use_homes.getState().set_current(home.uuid)}
                    />
                );
            })}

            <List.Item
                title="Add a home on the website"
                left={(props) => <List.Icon {...props} icon={material('add-home')} />}
                onPress={() => open_website('/homes/create')}
            />
        </Card>
    );
}

// Each home in a line, e.g. "3 rooms · 12 devices · 1 offline", by its uuid
function use_home_summaries() {
    const homes = use_homes((state) => state.homes);
    const rooms = use_homes((state) => state.rooms);
    const devices = use_devices((state) => state.devices);

    return useMemo(() => {
        const summaries = new Map();

        for (const home of homes) {
            const home_devices = devices.filter((device) => device.home_uuid === home.uuid);
            const offline = home_devices.filter((device) => !device.is_online).length;

            summaries.set(
                home.uuid,
                in_a_line([
                    pluralize(rooms.filter((room) => room.home_uuid === home.uuid).length, 'room'),
                    pluralize(home_devices.length, 'device'),
                    offline ? `${offline} offline` : null,
                ]),
            );
        }

        return summaries;
    }, [homes, rooms, devices]);
}

// The signed-in user: their initial, name and email
function Account() {
    const theme = useTheme();
    const user = use_app((state) => state.user);

    if (!user) {
        return null;
    }

    return (
        <View style={styles.account}>
            <Avatar.Text
                size={48}
                label={user.name.charAt(0).toUpperCase()}
                style={{ backgroundColor: theme.colors.primary }}
                color={theme.colors.onPrimary}
            />
            <View style={styles.account_text}>
                <Text variant="titleMedium" numberOfLines={1}>
                    {user.name}
                </Text>
                <Text variant="bodyMedium" numberOfLines={1} style={{ color: theme.colors.onSurfaceVariant }}>
                    {user.email}
                </Text>
            </View>
        </View>
    );
}

const styles = StyleSheet.create({
    page: {
        gap: 16,
        padding: 16,
        paddingBottom: 32,
    },
    card: {
        paddingVertical: 8,
        borderRadius: 28,
        overflow: 'hidden',
    },
    account: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 16,
        paddingHorizontal: 16,
        paddingVertical: 12,
    },
    account_text: {
        flex: 1,
        minWidth: 0,
    },
});
