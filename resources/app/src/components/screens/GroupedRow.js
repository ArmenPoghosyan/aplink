// One row of a rounded block of rows, as a day's activity and runs are listed:
// the block's first row has its top corners rounded, its last its bottom ones,
// and a thin gap shows between them
import { StyleSheet, View } from 'react-native';
import { useTheme } from 'react-native-paper';

export default function GroupedRow({ first, last, radius = 24, background, children }) {
    const theme = useTheme();

    const corners = {
        borderTopLeftRadius: first ? radius : 4,
        borderTopRightRadius: first ? radius : 4,
        borderBottomLeftRadius: last ? radius : 4,
        borderBottomRightRadius: last ? radius : 4,
    };

    return (
        <View style={[styles.row, corners, { backgroundColor: background ?? theme.colors.tile }, !first && styles.gap]}>
            {children}
        </View>
    );
}

const styles = StyleSheet.create({
    row: {
        overflow: 'hidden',
    },
    gap: {
        marginTop: 2,
    },
});
