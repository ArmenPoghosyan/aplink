// The round button in a tile's top corner, like the website's arrow: on the
// surface colour. Without `on_press` it only shows the icon, and a touch on it
// goes to the tile under it.
import { StyleSheet, View } from 'react-native';
import { useTheme } from 'react-native-paper';
import { IconButton } from '@/components/touchables';
import { MaterialIcons } from '@expo/vector-icons';
import { material } from '@/components/dashboard/material';

const SIZE = 36;
const ICON_SIZE = 20;

export default function CornerButton({ icon, label, on_press, loading = false, disabled = false }) {
    const theme = useTheme();

    if (!on_press) {
        return (
            <View style={[styles.circle, { backgroundColor: theme.colors.surface }]}>
                <MaterialIcons name={icon} size={24} color={theme.colors.onSurface} />
            </View>
        );
    }

    return (
        <IconButton
            icon={material(icon)}
            mode="contained"
            size={ICON_SIZE}
            containerColor={theme.colors.surface}
            iconColor={theme.colors.onSurface}
            style={styles.button}
            accessibilityLabel={label}
            loading={loading}
            disabled={disabled}
            onPress={on_press}
        />
    );
}

const styles = StyleSheet.create({
    circle: {
        width: SIZE,
        height: SIZE,
        borderRadius: SIZE / 2,
        alignItems: 'center',
        justifyContent: 'center',
        pointerEvents: 'none',
    },
    button: {
        width: SIZE,
        height: SIZE,
        margin: 0,
    },
});
