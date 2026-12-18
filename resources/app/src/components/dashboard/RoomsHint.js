// For those who arrange a home without rooms: a nudge to add some, in the
// home's settings (the website's .rooms-hint)
import { StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Text, useTheme } from 'react-native-paper';
import { Button } from '@/components/touchables';
import { MaterialIcons } from '@expo/vector-icons';
import { TILE_RADIUS } from '@/components/dashboard/grid';

export default function RoomsHint() {
    const theme = useTheme();
    const color = theme.colors.onTertiaryContainer;

    return (
        <View style={[styles.hint, { backgroundColor: theme.colors.tertiaryContainer }]}>
            <MaterialIcons name="meeting-room" size={24} color={color} />
            <View style={styles.text}>
                <Text variant="titleSmall" style={{ color }}>
                    Organize by room
                </Text>
                <Text variant="bodyMedium" style={{ color }}>
                    Put your devices in rooms to find them faster.
                </Text>
            </View>
            <Button mode="contained-tonal" onPress={() => router.push('/home/settings')}>
                Add rooms
            </Button>
        </View>
    );
}

const styles = StyleSheet.create({
    hint: {
        flexDirection: 'row',
        flexWrap: 'wrap',
        alignItems: 'center',
        gap: 16,
        paddingVertical: 16,
        paddingHorizontal: 20,
        borderRadius: TILE_RADIUS,
    },
    text: {
        flex: 1,
        minWidth: 160,
    },
});
