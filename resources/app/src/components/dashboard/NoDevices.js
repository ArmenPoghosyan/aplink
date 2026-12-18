// The dashboard of a home without devices yet (the website's .empty-state)
import { StyleSheet, View } from 'react-native';
import { Text, useTheme } from 'react-native-paper';
import { MaterialIcons } from '@expo/vector-icons';
import { TILE_RADIUS } from '@/components/dashboard/grid';

export default function NoDevices() {
    const theme = useTheme();

    return (
        <View style={[styles.box, { backgroundColor: theme.colors.surfaceContainerLow }]}>
            <View style={[styles.icon, { backgroundColor: theme.colors.primary }]}>
                <MaterialIcons name="devices-other" size={40} color={theme.colors.onPrimary} />
            </View>
            <Text variant="titleLarge" style={styles.title}>
                No devices yet
            </Text>
            <Text variant="bodyLarge" style={[styles.text, { color: theme.colors.onSurfaceVariant }]}>
                Devices appear here once a board linked to your account is added to this home and connects.
            </Text>
        </View>
    );
}

const styles = StyleSheet.create({
    box: {
        alignItems: 'center',
        marginTop: 8,
        paddingVertical: 56,
        paddingHorizontal: 24,
        borderRadius: TILE_RADIUS,
    },
    icon: {
        alignItems: 'center',
        justifyContent: 'center',
        width: 88,
        height: 88,
        borderRadius: TILE_RADIUS,
    },
    title: {
        marginTop: 24,
    },
    text: {
        maxWidth: 440,
        marginTop: 8,
        textAlign: 'center',
    },
});
