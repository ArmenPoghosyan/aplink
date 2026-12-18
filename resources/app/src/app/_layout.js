// The whole app: its look, light or dark as the phone is, and its screens.
// Signed out, only the sign-in screen can be opened; signed in, everything else.
import { useEffect } from 'react';
import { useColorScheme, View } from 'react-native';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { GestureHandlerRootView } from 'react-native-gesture-handler';
import { ActivityIndicator, PaperProvider } from 'react-native-paper';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import Notices from '@/components/Notices';
import { disconnect } from '@/live';
import { use_app } from '@/store/app';
import { use_auth } from '@/store/auth';
import { dark_theme, light_theme } from '@/theme';

// A device opens as a card over the dashboard, which stays in sight behind it:
// the card draws its own header and slides itself in and out (DeviceCard.js)
const device_card_options = {
    presentation: 'transparentModal',
    animation: 'none',
    headerShown: false,
    gestureEnabled: false,
    contentStyle: { backgroundColor: 'transparent' },
};

export default function RootLayout() {
    const theme = useColorScheme() === 'dark' ? dark_theme : light_theme;
    const status = use_auth((state) => state.status);

    useEffect(() => {
        use_auth.getState().restore();
    }, []);

    // Signed out, here or because the token stopped working: what was shown goes
    useEffect(() => {
        if (status === 'signed_out') {
            disconnect();
            use_app.setState({ loaded: false, user: null });
        }
    }, [status]);

    const screen_options = {
        headerStyle: { backgroundColor: theme.colors.surface },
        headerTintColor: theme.colors.onSurface,
        headerShadowVisible: false,
        contentStyle: { backgroundColor: theme.colors.background },
    };

    return (
        <GestureHandlerRootView style={{ flex: 1 }}>
            <SafeAreaProvider>
                <PaperProvider theme={theme}>
                    <StatusBar style={theme.dark ? 'light' : 'dark'} />

                    {status === 'loading' ? (
                        <View style={{ flex: 1, justifyContent: 'center', backgroundColor: theme.colors.background }}>
                            <ActivityIndicator />
                        </View>
                    ) : (
                        <Stack screenOptions={screen_options}>
                            <Stack.Protected guard={status === 'signed_in'}>
                                <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
                                <Stack.Screen name="device/[uuid]" options={device_card_options} />
                                <Stack.Screen name="group/[uuid]" options={{ presentation: 'modal', title: 'Group' }} />
                                <Stack.Screen name="automation/[uuid]" options={{ title: 'Runs' }} />
                                <Stack.Screen name="boards" options={{ title: 'Boards' }} />
                                <Stack.Screen name="home/settings" options={{ title: 'Home settings' }} />
                                <Stack.Screen name="room/[uuid]" options={{ presentation: 'modal', title: 'Room' }} />
                            </Stack.Protected>

                            <Stack.Protected guard={status === 'signed_out'}>
                                <Stack.Screen name="sign-in" options={{ headerShown: false }} />
                            </Stack.Protected>
                        </Stack>
                    )}

                    <Notices />
                </PaperProvider>
            </SafeAreaProvider>
        </GestureHandlerRootView>
    );
}
