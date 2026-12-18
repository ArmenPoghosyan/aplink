// The device card's header: a back button when one is needed, its title with a
// line under it, and its round buttons
import { StyleSheet, View } from 'react-native';
import { Text, useTheme } from 'react-native-paper';
import { IconButton } from '@/components/touchables';
import { material_icon } from '@/components/device/look';

// e.g. "Desk lamp" over "Living room", or "History" over "Desk lamp"
export function HeaderTitle({ title, subtitle }) {
    const theme = useTheme();

    return (
        <View style={styles.title}>
            <Text variant="titleMedium" numberOfLines={1}>
                {title}
            </Text>
            {subtitle ? (
                <Text variant="bodySmall" numberOfLines={1} style={{ color: theme.colors.onSurfaceVariant }}>
                    {subtitle}
                </Text>
            ) : null}
        </View>
    );
}

// The header in a row: `back` (a HeaderButton, or nothing), the title, then
// the buttons given as children
export function HeaderBar({ back = null, title, subtitle, children }) {
    return (
        <View style={styles.bar}>
            {back ?? <View style={styles.bar_start} />}
            <HeaderTitle title={title} subtitle={subtitle} />
            <HeaderButtons>{children}</HeaderButtons>
        </View>
    );
}

// A round icon button in the header, e.g. History or Close
export function HeaderButton({ icon, label, on_press }) {
    const theme = useTheme();

    return (
        <IconButton
            icon={material_icon(icon)}
            iconColor={theme.colors.onSurface}
            accessibilityLabel={label}
            onPress={on_press}
            style={styles.button}
        />
    );
}

// The header's buttons side by side
export function HeaderButtons({ children }) {
    return <View style={styles.buttons}>{children}</View>;
}

const styles = StyleSheet.create({
    bar: {
        flexDirection: 'row',
        alignItems: 'center',
        minHeight: 56,
        paddingHorizontal: 8,
    },
    // Lines the title up with the card's content when there's no back button
    bar_start: {
        width: 12,
    },
    title: {
        flex: 1,
        paddingHorizontal: 4,
    },
    button: {
        margin: 0,
    },
    buttons: {
        flexDirection: 'row',
        alignItems: 'center',
    },
});
