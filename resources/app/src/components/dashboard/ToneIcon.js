// An icon on a circle of its colour family (tone="violet"), as the website's
// group panel and group rows lead with
import { StyleSheet, View } from 'react-native';
import { useTheme } from 'react-native-paper';
import { MaterialIcons } from '@expo/vector-icons';
import { tone } from '@/theme';

export default function ToneIcon({ icon, tone: tone_name, size = 40 }) {
    const theme = useTheme();
    const colors = tone(theme, tone_name);

    return (
        <View style={[styles.circle, { width: size, height: size, borderRadius: size / 2, backgroundColor: colors.container }]}>
            <MaterialIcons name={icon} size={Math.round(size / 2)} color={colors.on_container} />
        </View>
    );
}

const styles = StyleSheet.create({
    circle: {
        alignItems: 'center',
        justifyContent: 'center',
    },
});
