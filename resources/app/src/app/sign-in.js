// Signing in on the website: the app shows a code and opens the website with
// it, where the user signs in and approves the code. Meanwhile the app asks
// every few seconds whether it has been approved, and opens the homes once it
// has. The app never sees the password.
import { useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import * as WebBrowser from 'expo-web-browser';
import { ActivityIndicator, Button, Text, useTheme } from 'react-native-paper';
import { SafeAreaView } from 'react-native-safe-area-context';
import { request_code, wait_for_approval } from '@/store/auth';

export default function SignIn() {
    const theme = useTheme();

    // The code being approved: { user_code, url, ... }, null before and after
    const [code, set_code] = useState(null);
    const [error, set_error] = useState(null);
    const [starting, set_starting] = useState(false);

    // Waiting stops when the screen closes or the user cancels
    const cancelled = useRef(false);

    useEffect(() => () => (cancelled.current = true), []);

    const sign_in = async () => {
        set_error(null);
        set_starting(true);
        cancelled.current = false;

        try {
            const new_code = await request_code();

            set_code(new_code);
            WebBrowser.openBrowserAsync(new_code.url);

            // Signed in, the layout opens the homes in place of this screen
            if (await wait_for_approval(new_code, () => cancelled.current)) {
                close_browser();
            }
        } catch (failure) {
            set_error(failure.message ?? "Couldn't reach the server. Check the connection and try again.");
            set_code(null);
            close_browser();
        } finally {
            set_starting(false);
        }
    };

    const cancel = () => {
        cancelled.current = true;
        set_code(null);
    };

    return (
        <SafeAreaView style={[styles.screen, { backgroundColor: theme.colors.background }]}>
            <View style={styles.content}>
                <Text variant="displaySmall" style={[styles.brand, { color: theme.colors.primary }]}>
                    aplink
                </Text>

                {code ? (
                    <>
                        <Text variant="titleMedium" style={styles.centered}>
                            Approve this code on the website
                        </Text>
                        <Text
                            variant="displaySmall"
                            selectable
                            style={[styles.code, { backgroundColor: theme.colors.surfaceContainerHigh }]}
                        >
                            {code.user_code}
                        </Text>
                        <View style={styles.waiting}>
                            <ActivityIndicator size="small" />
                            <Text variant="bodyMedium" style={{ color: theme.colors.onSurfaceVariant }}>
                                Waiting for you to approve it…
                            </Text>
                        </View>
                        <Button mode="contained-tonal" icon="open-in-new" onPress={() => WebBrowser.openBrowserAsync(code.url)}>
                            Open the website again
                        </Button>
                        <Button onPress={cancel}>Cancel</Button>
                    </>
                ) : (
                    <>
                        <Text variant="bodyLarge" style={[styles.centered, { color: theme.colors.onSurfaceVariant }]}>
                            Sign in with your aplink account on the website. The app never sees your password.
                        </Text>
                        {error ? (
                            <Text variant="bodyMedium" style={[styles.centered, { color: theme.colors.error }]}>
                                {error}
                            </Text>
                        ) : null}
                        <Button mode="contained" onPress={sign_in} loading={starting} disabled={starting} style={styles.button}>
                            Sign in
                        </Button>
                    </>
                )}
            </View>
        </SafeAreaView>
    );
}

// The browser closes on its own on iPhones; on Android the user goes back to the app
function close_browser() {
    try {
        WebBrowser.dismissBrowser();
    } catch {
        // Not on this platform
    }
}

const styles = StyleSheet.create({
    screen: {
        flex: 1,
    },
    content: {
        flex: 1,
        justifyContent: 'center',
        gap: 20,
        padding: 32,
    },
    brand: {
        textAlign: 'center',
        fontWeight: '700',
        marginBottom: 12,
    },
    centered: {
        textAlign: 'center',
    },
    code: {
        textAlign: 'center',
        letterSpacing: 6,
        fontWeight: '600',
        paddingVertical: 16,
        borderRadius: 16,
        overflow: 'hidden',
    },
    waiting: {
        flexDirection: 'row',
        justifyContent: 'center',
        alignItems: 'center',
        gap: 12,
    },
    button: {
        marginTop: 8,
    },
});
