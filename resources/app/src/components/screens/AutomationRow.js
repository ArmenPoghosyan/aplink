// One row of the Scenes tab: a scene's icon, name and a line about it, which
// opens its runs, then its buttons (`children`)
import { StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Text, useTheme } from 'react-native-paper';
import { TouchableRipple } from '@/components/touchables';
import ToneIcon from '@/components/screens/ToneIcon';

export default function AutomationRow({ automation, icon, tone, subtitle, children }) {
    const theme = useTheme();

    return (
        <View style={[styles.row, { backgroundColor: theme.colors.tile }]}>
            <TouchableRipple
                style={styles.main}
                onPress={() => router.push(`/automation/${automation.uuid}`)}
                accessibilityRole="button"
                accessibilityLabel={`${automation.name}: its runs`}
            >
                <View style={styles.main_inner}>
                    <ToneIcon icon={icon} tone={tone} size={48} radius={16} icon_size={24} />
                    <View style={styles.text}>
                        <Text variant="titleMedium" numberOfLines={1}>
                            {automation.name}
                        </Text>
                        <Text variant="bodyMedium" numberOfLines={1} style={{ color: theme.colors.onSurfaceVariant }}>
                            {subtitle}
                        </Text>
                    </View>
                </View>
            </TouchableRipple>

            <View style={styles.actions}>{children}</View>
        </View>
    );
}

const styles = StyleSheet.create({
    row: {
        flexDirection: 'row',
        alignItems: 'center',
        borderRadius: 28,
        overflow: 'hidden',
    },
    main: {
        flex: 1,
        minWidth: 0,
    },
    main_inner: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 16,
        paddingVertical: 14,
        paddingLeft: 14,
        paddingRight: 4,
    },
    text: {
        flex: 1,
        minWidth: 0,
    },
    actions: {
        flexDirection: 'row',
        alignItems: 'center',
        paddingRight: 12,
    },
});
