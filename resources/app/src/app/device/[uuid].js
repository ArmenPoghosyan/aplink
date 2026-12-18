// A device's screen, the website's device sheet: a card over the dashboard
// (DeviceCard.js), which the dashboard opens with router.push(`/device/${uuid}`).
// It shows the device's controls, and from them a light's colour, every setting
// of a mode (e.g. all the effects), the history, or the settings for the people
// who manage the home. Back goes from any of those to the controls, and from
// the controls closes the card.
import { useEffect, useMemo, useRef, useState } from 'react';
import { BackHandler, StyleSheet, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { ScrollView } from 'react-native-gesture-handler';
import { ActivityIndicator, Text, useTheme } from 'react-native-paper';
import { Button } from '@/components/touchables';
import { can_control, device_colors, mode_options } from '@/lib/devices';
import { use_app } from '@/store/app';
import { use_catalog } from '@/store/catalog';
import { use_device } from '@/store/devices';
import { use_homes, use_rooms_of } from '@/store/homes';
import ColorPicker from '@/components/device/ColorPicker';
import DeviceControls from '@/components/device/DeviceControls';
import DeviceCard from '@/components/device/DeviceCard';
import { HeaderBar, HeaderButton } from '@/components/device/DeviceHeader';
import DeviceHistory from '@/components/device/DeviceHistory';
import DeviceSettings from '@/components/device/DeviceSettings';
import { device_parts, set_and_switch_on } from '@/components/device/device_parts';
import ModeList from '@/components/device/ModeList';

// Back where the screen was opened from, or the dashboard when it was opened by
// a link. The card has slid away by then.
const leave = () => (router.canGoBack() ? router.back() : router.replace('/'));

export default function DeviceScreen() {
    const { uuid } = useLocalSearchParams();
    const theme = useTheme();

    const device = use_device(uuid);
    const loaded = use_app((state) => state.loaded);
    const abilities = use_catalog((state) => state.abilities);
    const device_type = use_catalog((state) => state.type_of(device));
    const rooms = use_rooms_of(device?.home_uuid);

    // The people who own the home rename the device and move it between rooms
    const can_manage = use_homes((state) => state.homes.find((home) => home.uuid === device?.home_uuid)?.can_manage ?? false);

    // controls, color (the big colour picker), mode (every setting of one mode), history or settings
    const [view, set_view] = useState('controls');

    // The mode whose settings are all listed, in the mode view
    const [browsed_field, set_browsed_field] = useState(null);

    const parts = useMemo(() => (device ? device_parts(device, abilities) : null), [device, abilities]);

    // The card, which slides away before the screen goes
    const card = useRef(null);
    const close = () => card.current?.close();

    // Android's back button goes back to the controls first, then closes the card
    useEffect(() => {
        const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
            if (view === 'controls') {
                card.current?.close();
            } else {
                set_view('controls');
            }

            return true;
        });

        return () => subscription.remove();
    }, [view]);

    if (!device) {
        return (
            <DeviceCard
                ref={card}
                on_closed={leave}
                header={
                    <HeaderBar title="">
                        <HeaderButton icon="close" label="Close" on_press={close} />
                    </HeaderBar>
                }
            >
                <MissingDevice loading={!loaded} on_close={close} />
            </DeviceCard>
        );
    }

    const colors = device_colors(device, device_type, abilities, theme);
    const controllable = can_control(device);
    const browsed_mode = parts.modes.find((mode) => mode.field === browsed_field) ?? null;
    const room_name = rooms.find((room) => room.uuid === device.room_uuid)?.name;

    // A view whose control the device no longer has shows the controls
    const shown_view = (view === 'color' && !parts.color) || (view === 'mode' && !browsed_mode) ? 'controls' : view;

    const titles = {
        controls: device.name,
        color: parts.color?.control.label,
        mode: browsed_mode?.control.label,
        history: 'History',
        settings: 'Device settings',
    };

    const title = titles[shown_view];
    const subtitle = shown_view === 'controls' ? (room_name ?? device_type.name) : device.name;

    const browse = (mode) => {
        set_browsed_field(mode.field);
        set_view('mode');
    };

    // Another device of the same board, opened from the settings in place of this one
    const open_device = (other_uuid) => router.setParams({ uuid: other_uuid });

    const header = (
        <HeaderBar
            title={title}
            subtitle={subtitle}
            back={
                shown_view === 'controls' ? null : (
                    <HeaderButton icon="arrow-back" label="Back to controls" on_press={() => set_view('controls')} />
                )
            }
        >
            {shown_view === 'controls' && parts.has_history && (
                <HeaderButton icon="history" label="History" on_press={() => set_view('history')} />
            )}
            {shown_view === 'controls' && can_manage && (
                <HeaderButton icon="settings" label="Device settings" on_press={() => set_view('settings')} />
            )}
            <HeaderButton icon="close" label="Close" on_press={close} />
        </HeaderBar>
    );

    return (
        <DeviceCard ref={card} on_closed={leave} header={header}>

            {shown_view === 'controls' && (
                <DeviceControls
                    key={device.uuid}
                    device={device}
                    device_type={device_type}
                    abilities={abilities}
                    parts={parts}
                    colors={colors}
                    on_open_color={() => set_view('color')}
                    on_browse={browse}
                />
            )}

            {shown_view === 'color' && (
                <ScrollView contentContainerStyle={styles.color}>
                    <ColorPicker
                        key={device.uuid}
                        value={device.state[parts.color.field] ?? null}
                        disabled={!controllable}
                        on_change={(value) => set_and_switch_on(device, abilities, parts.color.field, value)}
                    />
                </ScrollView>
            )}

            {shown_view === 'mode' && (
                <ModeList
                    key={`${device.uuid}/${browsed_mode.field}`}
                    options={mode_options(device, browsed_mode)}
                    value={device.state[browsed_mode.field] ?? null}
                    label={browsed_mode.control.label}
                    disabled={!controllable}
                    colors={colors}
                    on_change={(value) => set_and_switch_on(device, abilities, browsed_mode.field, value)}
                />
            )}

            {shown_view === 'history' && <DeviceHistory key={device.uuid} device={device} colors={colors} />}

            {shown_view === 'settings' && (
                <DeviceSettings
                    key={device.uuid}
                    device={device}
                    device_type={device_type}
                    has_color={Boolean(parts.color)}
                    colors={colors}
                    on_open_device={open_device}
                />
            )}
        </DeviceCard>
    );
}

// While the app is loading, or once the device is gone, e.g. deleted elsewhere
function MissingDevice({ loading, on_close }) {
    const theme = useTheme();

    return (
        <View style={styles.missing}>
            {loading ? (
                <ActivityIndicator />
            ) : (
                <>
                    <Text variant="titleMedium">This device is no longer here</Text>
                    <Text variant="bodyMedium" style={[styles.centered, { color: theme.colors.onSurfaceVariant }]}>
                        It may have been removed, or its board moved to another home.
                    </Text>
                    <Button mode="contained-tonal" onPress={on_close}>
                        Close
                    </Button>
                </>
            )}
        </View>
    );
}

const styles = StyleSheet.create({
    color: {
        paddingHorizontal: 24,
        paddingTop: 16,
        paddingBottom: 32,
    },
    missing: {
        flex: 1,
        alignItems: 'center',
        justifyContent: 'center',
        gap: 16,
        padding: 32,
    },
    centered: {
        textAlign: 'center',
    },
});
