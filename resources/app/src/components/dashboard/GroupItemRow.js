// A device or scene on the group screen, ticked when it's in the group: its
// icon on its colour family, its name, and `caption` (e.g. "In Ceiling lights")
import { StyleSheet } from 'react-native';
import { Checkbox, List } from '@/components/touchables';
import ToneIcon from '@/components/dashboard/ToneIcon';

export default function GroupItemRow({ icon, tone, name, caption, checked, on_toggle }) {
    return (
        <List.Item
            title={name}
            titleStyle={styles.name}
            description={caption || null}
            style={styles.row}
            left={() => <ToneIcon icon={icon} tone={tone} />}
            right={() => <Checkbox.Android status={checked ? 'checked' : 'unchecked'} onPress={on_toggle} />}
            accessibilityRole="checkbox"
            accessibilityState={{ checked }}
            onPress={on_toggle}
        />
    );
}

const styles = StyleSheet.create({
    row: {
        borderRadius: 16,
    },
    name: {
        fontWeight: '700',
    },
});
