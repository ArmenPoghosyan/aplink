// The colours of a light running an effect, left to right across the view
// it's in, or across `width` points from its left edge when given: `amount` of
// each mixed into the tile's colour, as the website's .device-tile--effect
// gradient. React Native draws the gradient itself; the first colour still
// shows where a gradient can't be drawn.
import { StyleSheet, View } from 'react-native';
import { useTheme } from 'react-native-paper';
import { mix } from '@/lib/devices';

// Rose, amber, green, cyan and violet
const SPECTRUM = ['#e5487a', '#f2a900', '#22a06b', '#0e9fb8', '#7c5cfa'];

export default function Spectrum({ amount, width = null }) {
    const theme = useTheme();
    const colors = SPECTRUM.map((color) => mix(color, theme.colors.tile, amount));

    return (
        <View
            style={[
                styles.spectrum,
                width ? { width } : styles.whole,
                { backgroundColor: colors[0], backgroundImage: `linear-gradient(to right, ${colors.join(', ')})` },
            ]}
        />
    );
}

const styles = StyleSheet.create({
    spectrum: {
        position: 'absolute',
        top: 0,
        bottom: 0,
        left: 0,
    },
    whole: {
        right: 0,
    },
});
