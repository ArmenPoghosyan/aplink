// An icon on a coloured circle or rounded square, as the website's rows and
// cards lead with: in a colour family (tone="violet"), in the given colours,
// or else in the secondary container's
import { StyleSheet, View } from 'react-native';
import { MaterialIcons } from '@expo/vector-icons';
import { useTheme } from 'react-native-paper';
import { tone as tone_colors } from '@/theme';

export default function ToneIcon({ icon, tone, background, color, size = 40, radius = size / 2, icon_size = Math.round(size / 2) }) {
    const theme = useTheme();
    const colors = tone
        ? tone_colors(theme, tone)
        : { container: theme.colors.secondaryContainer, on_container: theme.colors.onSecondaryContainer };

    return (
        <View style={[styles.icon, { width: size, height: size, borderRadius: radius, backgroundColor: background ?? colors.container }]}>
            <MaterialIcons name={icon} size={icon_size} color={color ?? colors.on_container} />
        </View>
    );
}

const styles = StyleSheet.create({
    icon: {
        alignItems: 'center',
        justifyContent: 'center',
    },
});
