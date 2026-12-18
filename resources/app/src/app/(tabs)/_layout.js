// The signed-in app: its homes load once, then the tabs. Without a home yet,
// the user makes one on the website first.
import { useEffect } from 'react';
import { StyleSheet, View } from 'react-native';
import { Tabs } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { MaterialIcons } from '@expo/vector-icons';
import { ActivityIndicator, Button, Text, useTheme } from 'react-native-paper';
import { SERVER } from '@/config';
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

    if (!loaded) {
        return (
            <View style={[styles.centered, { backgroundColor: theme.colors.background }]}>
                <ActivityIndicator />
            </View>
        );
    }

    if (!has_home) {
        return (
            <View style={[styles.centered, { backgroundColor: theme.colors.background }]}>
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
            <Tabs.Screen name="automations" options={{ title: 'Automations', tabBarIcon: tab_icon('auto-awesome') }} />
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
});
