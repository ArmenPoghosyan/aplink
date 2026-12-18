// What a list shows while there's nothing in it: an icon, a title, and a line
// on what will show up there
import { StyleSheet, View } from 'react-native';
import { MaterialIcons } from '@expo/vector-icons';
import { Text, useTheme } from 'react-native-paper';

export default function EmptyState({ icon, title, text }) {
    const theme = useTheme();

    return (
        <View style={[styles.box, { backgroundColor: theme.colors.surfaceContainerLow }]}>
            {icon ? <MaterialIcons name={icon} size={40} color={theme.colors.onSurfaceVariant} /> : null}
            <Text variant="titleMedium" style={styles.text}>
                {title}
            </Text>
            {text ? (
                <Text variant="bodyMedium" style={[styles.text, { color: theme.colors.onSurfaceVariant }]}>
                    {text}
                </Text>
            ) : null}
        </View>
    );
}

const styles = StyleSheet.create({
    box: {
        alignItems: 'center',
        gap: 8,
        paddingVertical: 48,
        paddingHorizontal: 24,
        borderRadius: 28,
    },
    text: {
        textAlign: 'center',
    },
});
