// A device's controls, built from its abilities. Its one main control — the
// level, or the power for a device without one — is the big thing in the
// middle, with the power and the colour beside the headline over it. Then its
// modes, used the most, and what it measures with a chart. Opened with
// key={device.uuid}, so another device starts on its own first chart.
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { ScrollView } from 'react-native-gesture-handler';
import { Text, useTheme } from 'react-native-paper';
import { MaterialIcons } from '@expo/vector-icons';
import { can_control, is_active, is_on, last_seen_text, mode_options, slider_changes, status_text } from '@/lib/devices';
import { icon_name } from '@/lib/icons';
import { use_devices } from '@/store/devices';
import ColorButton from '@/components/device/ColorButton';
import { set_and_switch_on } from '@/components/device/device_parts';
import ModePicker from '@/components/device/ModePicker';
import PillSlider from '@/components/device/PillSlider';
import PowerPill from '@/components/device/PowerPill';
import ReadingChart from '@/components/device/ReadingChart';
import ReadingTiles from '@/components/device/ReadingTiles';
import RoundButton from '@/components/device/RoundButton';

// Why a device can't be controlled right now, or null when it can
function device_notice(device, parts) {
    if (!device.is_online) {
        return {
            icon: 'wifi-off',
            text: `${last_seen_text(device.board)}. It can't be controlled until its board is back online.`,
        };
    }

    // A sensor only ever reports, so there's nothing to explain
    const has_controls = parts.toggle || parts.sliders.length || parts.color || parts.modes.length;

    if (device.is_passive && has_controls) {
        return { icon: 'visibility', text: 'This device only reports its state.' };
    }

    return null;
}

// The icon at the bottom of a slider: its own, like brightness's sun, or the
// device's when it's the only slider
function slider_icon(slider, slider_count, device_type) {
    if (slider.control.icon) {
        return icon_name(slider.control.icon);
    }

    return slider_count === 1 ? icon_name(device_type.icon) : null;
}

export default function DeviceControls({
    device,
    device_type,
    abilities,
    // From device_parts()
    parts,
    // The device's { container, on_container, solid, on_solid }
    colors,
    on_open_color,
    on_browse,
}) {
    const { toggle, sliders, color, modes, readings, chartable } = parts;

    const on = is_on(device, abilities);
    const active = device.is_online && is_active(device, abilities);
    const controllable = can_control(device);
    const notice = device_notice(device, parts);

    const set_state = (changes) => use_devices.getState().set_state(device.uuid, changes);
    const toggle_power = () => set_state({ [toggle.field]: !on });

    // Slider levels while they're being dragged, shown in the headline. { field: value }
    const [preview, set_preview] = useState({});

    // A slider's level while it's dragged; value is null once the finger is lifted
    const preview_slider = (slider, value) =>
        set_preview((current) => {
            const next = { ...current, [slider.field]: value };

            if (value === null) {
                delete next[slider.field];
            }

            return next;
        });

    const commit_slider = (slider, value) => set_state(slider_changes(device, abilities, slider, value));

    // The big text over the main control: the level being dragged, or the device's state
    const dragged = sliders.find((slider) => preview[slider.field] !== undefined);
    const headline = dragged ? `${preview[dragged.field]}${dragged.control.unit ?? ''}` : status_text(device, abilities);

    // Names the level under the headline, e.g. "Brightness"
    const shows_level = sliders.length > 0 && device.is_online && on !== false;
    const headline_label = shows_level ? sliders[0].control.label : '';

    // The reading whose chart is shown, picked by its tile; the first one until then
    const [charted_field, set_charted_field] = useState(null);
    const charted = chartable.find((reading) => reading.field === charted_field) ?? chartable[0] ?? null;

    return (
        <ScrollView contentContainerStyle={styles.controls}>
            {notice && <Notice icon={notice.icon} text={notice.text} />}

            {/* Power, the level or state, and the colour in one row */}
            {(toggle || sliders.length > 0 || color) && (
                <View style={styles.hero}>
                    <View style={styles.hero_side}>
                        {toggle && sliders.length > 0 && (
                            <RoundButton
                                icon="power-settings-new"
                                label={on ? 'Turn off' : 'Turn on'}
                                on={active}
                                disabled={!controllable}
                                colors={colors}
                                on_press={toggle_power}
                            />
                        )}
                    </View>

                    <Headline text={headline} label={headline_label} />

                    <View style={styles.hero_side}>
                        {color && (
                            <ColorButton
                                value={device.state[color.field] ?? null}
                                label={color.control.label}
                                disabled={!controllable}
                                on_press={on_open_color}
                            />
                        )}
                    </View>
                </View>
            )}

            {/* The level, or the power of a device without one. Shorter when modes follow. */}
            {sliders.length > 0 ? (
                <View style={styles.sliders}>
                    {sliders.map((slider) => (
                        <View key={slider.field} style={styles.slider}>
                            <PillSlider
                                value={Number(device.state[slider.field] ?? slider.min ?? 0)}
                                min={slider.min ?? 0}
                                max={slider.max ?? 100}
                                active={active}
                                disabled={!controllable}
                                compact={modes.length > 0}
                                icon={slider_icon(slider, sliders.length, device_type)}
                                label={slider.control.label}
                                unit={slider.control.unit ?? ''}
                                colors={colors}
                                on_preview={(value) => preview_slider(slider, value)}
                                on_change={(value) => commit_slider(slider, value)}
                            />
                            {sliders.length > 1 && <MutedLabel text={slider.control.label} />}
                        </View>
                    ))}
                </View>
            ) : (
                toggle && (
                    <PowerPill on={active} disabled={!controllable} compact={modes.length > 0} colors={colors} on_press={toggle_power} />
                )
            )}

            {/* Used the most, so straight under the main control */}
            {modes.length > 0 && (
                <View style={styles.modes}>
                    {modes.map((mode) => (
                        <ModePicker
                            key={mode.field}
                            options={mode_options(device, mode)}
                            value={device.state[mode.field] ?? null}
                            label={mode.control.label}
                            icon={mode.control.icon ?? null}
                            disabled={!controllable}
                            colors={colors}
                            on_change={(value) => set_and_switch_on(device, abilities, mode.field, value)}
                            on_browse={() => on_browse(mode)}
                        />
                    ))}
                </View>
            )}

            {/* With several readings, each tile picks the chart under them */}
            {readings.length > 0 && (
                <ReadingTiles
                    device={device}
                    readings={readings}
                    charted_field={chartable.length > 1 ? charted?.field : null}
                    colors={colors}
                    on_pick={set_charted_field}
                />
            )}

            {charted && <ReadingChart key={charted.field} device={device} reading={charted} colors={colors} />}
        </ScrollView>
    );
}

// The level or state in big type, with what it is under it
function Headline({ text, label }) {
    return (
        <View style={styles.headline}>
            <Text variant="displayLarge" numberOfLines={1} adjustsFontSizeToFit style={styles.centered}>
                {text}
            </Text>
            {label ? <MutedLabel text={label} /> : null}
        </View>
    );
}

function MutedLabel({ text }) {
    const theme = useTheme();

    return (
        <Text variant="titleSmall" style={[styles.centered, { color: theme.colors.onSurfaceVariant }]}>
            {text}
        </Text>
    );
}

// Why the controls don't respond, e.g. while the board is offline
function Notice({ icon, text }) {
    const theme = useTheme();

    return (
        <View style={[styles.notice, { backgroundColor: theme.colors.surfaceContainerHigh }]}>
            <MaterialIcons name={icon} size={20} color={theme.colors.onSurfaceVariant} />
            <Text variant="bodyMedium" style={[styles.notice_text, { color: theme.colors.onSurfaceVariant }]}>
                {text}
            </Text>
        </View>
    );
}

const styles = StyleSheet.create({
    controls: {
        alignItems: 'center',
        gap: 24,
        paddingHorizontal: 24,
        paddingTop: 16,
        paddingBottom: 32,
    },
    hero: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        width: '100%',
    },
    // Kept even when empty, so the headline stays in the middle
    hero_side: {
        width: 64,
    },
    headline: {
        flex: 1,
        minWidth: 0,
    },
    centered: {
        textAlign: 'center',
    },
    sliders: {
        flexDirection: 'row',
        justifyContent: 'center',
        gap: 20,
    },
    slider: {
        alignItems: 'center',
        gap: 8,
    },
    modes: {
        gap: 12,
        width: '100%',
    },
    notice: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        width: '100%',
        paddingVertical: 12,
        paddingHorizontal: 16,
        borderRadius: 16,
    },
    notice_text: {
        flex: 1,
    },
});
