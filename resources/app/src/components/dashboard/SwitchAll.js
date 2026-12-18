// "Turn on all" and "Turn off all" for a room's or a group's devices, each
// shown only when it would change something (the website's
// Components/Homes/SwitchAll.vue). Each board gets one message for all of its
// devices, so they switch together.
import { StyleSheet, View } from 'react-native';
import { useTheme } from 'react-native-paper';
import { Button } from '@/components/touchables';
import { material } from '@/components/dashboard/material';
import { can_control, find_control, is_on } from '@/lib/devices';
import { use_catalog } from '@/store/catalog';
import { use_devices } from '@/store/devices';

export default function SwitchAll({ devices, style }) {
    const theme = useTheme();
    const abilities = use_catalog((state) => state.abilities);

    // Those that can be switched on and off right now
    const switchable = devices.filter((device) => can_control(device) && find_control(device, abilities, 'toggle'));

    const can_switch_all = (on) => switchable.length > 1 && switchable.some((device) => is_on(device, abilities) !== on);

    const switch_all = (on) =>
        use_devices.getState().set_states(
            Object.fromEntries(
                switchable
                    .filter((device) => is_on(device, abilities) !== on)
                    .map((device) => [device.uuid, { [find_control(device, abilities, 'toggle').field]: on }]),
            ),
        );

    const can_switch_on = can_switch_all(true);
    const can_switch_off = can_switch_all(false);

    if (!can_switch_on && !can_switch_off) {
        return null;
    }

    return (
        <View style={[styles.row, style]}>
            {can_switch_on ? (
                <Button compact icon={material('toggle-on')} textColor={theme.colors.onSurface} onPress={() => switch_all(true)}>
                    Turn on all
                </Button>
            ) : null}
            {can_switch_off ? (
                <Button compact icon={material('toggle-off')} textColor={theme.colors.onSurface} onPress={() => switch_all(false)}>
                    Turn off all
                </Button>
            ) : null}
        </View>
    );
}

const styles = StyleSheet.create({
    row: {
        flexDirection: 'row',
        flexWrap: 'wrap',
        gap: 4,
    },
});
