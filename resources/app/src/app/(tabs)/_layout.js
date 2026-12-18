// The signed-in app: its homes load once, then the tabs. Without a home yet,
// the user makes one on the website first.
import { useEffect } from 'react';
import { StyleSheet, View } from 'react-native';
import { Tabs } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { MaterialIcons } from '@expo/vector-icons';
import { ActivityIndicator, Text, useTheme } from 'react-native-paper';
import Logo from '@/components/Logo';
import { Button } from '@/components/touchables';
import { SERVER } from '@/config';
import { tap } from '@/lib/haptics';
import { use_app } from '@/store/app';
import { use_homes } from '@/store/homes';

const tab_icon =
    (name) =>
    ({ color, size }) => <MaterialIcons name={name} color={color} size={size} />;

export default function TabsLayout() {
    const theme = useTheme();
    const loaded = use_app((state) => state.loaded);
    const has_home = use_homes((state) => state.homes.length > 0);

    useEffect(() => {
        use_app.getState().load();
    }, []);

    // The logo at the launch screen's size and place, so it carries straight on
    if (!loaded) {
        return (
            <View style={[styles.centered, { backgroundColor: theme.colors.background }]}>
                <Logo mark_only height={90} />
                <ActivityIndicator style={styles.loading} />
            </View>
        );
    }

    if (!has_home) {
        return (
            <View style={[styles.centered, { backgroundColor: theme.colors.background }]}>
                <Logo height={40} style={styles.logo} />
                <Text variant="titleLarge">No home yet</Text>
                <Text variant="bodyMedium" style={[styles.text, { color: theme.colors.onSurfaceVariant }]}>
                    Make your first home on the website, then come back.
                </Text>
                <Button mode="contained" onPress={() => WebBrowser.openBrowserAsync(`${SERVER}/homes/create`)}>
                    Open the website
                </Button>
                <Button onPress={() => use_app.getState().refresh_after_push()}>I've made one</Button>
            </View>
        );
    }

    return (
        <Tabs
            screenListeners={{ tabPress: tap }}
            screenOptions={{
                headerStyle: { backgroundColor: theme.colors.surface },
                headerTintColor: theme.colors.onSurface,
                headerShadowVisible: false,
                tabBarStyle: { backgroundColor: theme.colors.surfaceContainer, borderTopWidth: 0 },
                tabBarActiveTintColor: theme.colors.onSecondaryContainer,
                tabBarInactiveTintColor: theme.colors.onSurfaceVariant,
                sceneStyle: { backgroundColor: theme.colors.background },
            }}
        >
            <Tabs.Screen name="index" options={{ title: 'Home', tabBarIcon: tab_icon('home') }} />
            <Tabs.Screen name="scenes" options={{ title: 'Scenes', tabBarIcon: tab_icon('auto-awesome') }} />
            <Tabs.Screen name="activity" options={{ title: 'Activity', tabBarIcon: tab_icon('history') }} />
            <Tabs.Screen name="more" options={{ title: 'More', tabBarIcon: tab_icon('more-horiz') }} />
        </Tabs>
    );
}

const styles = StyleSheet.create({
    centered: {
        flex: 1,
        justifyContent: 'center',
        alignItems: 'center',
        gap: 16,
        padding: 32,
    },
    text: {
        textAlign: 'center',
    },
    // Hangs below the centred logo, so the logo stays where the launch screen had it
    loading: {
        position: 'absolute',
        bottom: '30%',
    },
    logo: {
        marginBottom: 16,
    },
});
