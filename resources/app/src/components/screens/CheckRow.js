// A row to tick in a checklist: its icon, title and an optional line under it,
// and a checkbox. Tapping anywhere on it ticks or unticks it.
import { StyleSheet, View } from 'react-native';
import { Text, useTheme } from 'react-native-paper';
import { Checkbox, TouchableRipple } from '@/components/touchables';

export default function CheckRow({ icon, title, caption, checked, on_toggle }) {
    const theme = useTheme();

    return (
        <TouchableRipple
            style={styles.ripple}
            accessibilityRole="checkbox"
            accessibilityState={{ checked }}
            onPress={on_toggle}
        >
            <View style={styles.row}>
                {icon}
                <View style={styles.text}>
                    <Text variant="bodyLarge" numberOfLines={1} style={styles.title}>
                        {title}
                    </Text>
                    {caption ? (
                        <Text variant="bodySmall" numberOfLines={1} style={{ color: theme.colors.onSurfaceVariant }}>
                            {caption}
                        </Text>
                    ) : null}
                </View>
                <Checkbox.Android status={checked ? 'checked' : 'unchecked'} onPress={on_toggle} />
            </View>
        </TouchableRipple>
    );
}

const styles = StyleSheet.create({
    ripple: {
        borderRadius: 16,
        overflow: 'hidden',
    },
    row: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 16,
        paddingVertical: 8,
        paddingLeft: 8,
        paddingRight: 4,
    },
    text: {
        flex: 1,
        minWidth: 0,
    },
    title: {
        fontWeight: '500',
    },
});
