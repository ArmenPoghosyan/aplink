// A device as a tile on the dashboard (the website's Components/Devices/DeviceTile.vue).
// Tapping a device that switches turns it on or off, and its arrow opens all
// of its controls; any other device opens its controls when tapped. A sideways
// drag sets its slider level (e.g. brightness), shown as a fill. Holding it
// still picks it up to move it, for those who arrange the home, or else opens
// its controls.
import { memo, useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { usePanGesture } from 'react-native-gesture-handler';
import { useTheme } from 'react-native-paper';
import Animated, { Easing, useAnimatedStyle, useSharedValue, withTiming } from 'react-native-reanimated';
import CornerButton from '@/components/dashboard/CornerButton';
import { use_dashboard } from '@/components/dashboard/DashboardContext';
import Spectrum from '@/components/dashboard/Spectrum';
import TileFrame from '@/components/dashboard/TileFrame';
import { use_tile_gestures } from '@/components/dashboard/use_tile_gestures';
import {
    can_control,
    device_colors,
    device_readings,
    find_control,
    is_active,
    is_on,
    mix,
    reading_text,
    running_effect,
    slider_changes,
    status_text,
    tone_of,
} from '@/lib/devices';
import { use_fade } from '@/lib/fade';
import { tap, tick, tick_level, toggle as toggle_feel } from '@/lib/haptics';
import { icon_name } from '@/lib/icons';
import { use_catalog } from '@/store/catalog';
import { use_devices } from '@/store/devices';
import { tone } from '@/theme';

// How far a finger goes sideways before it drags the level, or up or down before it scrolls the page
const SLIDE_START = 8;

function DeviceTile({ device, shape }) {
    const theme = useTheme();
    const abilities = use_catalog((state) => state.abilities);
    const device_type = use_catalog((state) => state.type_of(device));
    const { open_device } = use_dashboard();
    const [size, set_size] = useState({ width: 0, height: 0 });

    const toggle = find_control(device, abilities, 'toggle');
    const slider = find_control(device, abilities, 'slider');
    const controllable = can_control(device);
    const switchable = Boolean(toggle) && controllable;
    const on = is_on(device, abilities);
    const active = device.is_online && is_active(device, abilities);

    // A device that only measures, like a sensor, is tinted while it reports
    const readings = device.is_online ? device_readings(device, abilities) : [];
    const reporting = !toggle && readings.length > 0;

    // A light running an effect isn't one colour, so its tile shows many instead
    const effect = device.is_online ? running_effect(device, abilities) : null;
    const colors = effect ? tone(theme, tone_of(device, device_type)) : device_colors(device, device_type, abilities, theme);

    const slide = use_slide({ device, abilities, slider, active, enabled: Boolean(slider) && controllable, width: size.width });

    const open = () => open_device(device.uuid);

    const { gesture, pressed_style } = use_tile_gestures({
        on_tap: () => (switchable ? use_devices.getState().set_state(device.uuid, { [toggle.field]: !on }) : open()),
        on_long_press: open,
        // Switching it feels like a switch
        haptic: switchable ? toggle_feel : tap,
        extra: [slide.gesture],
    });

    const status = tile_status({ device, abilities, device_type, slider, on, effect, reporting, readings, level: slide.level });
    const label = switchable ? `${device.name}, ${status}. Turn ${on ? 'off' : 'on'}` : `${device.name}, ${status}. Open controls`;

    // On: a dimmer tint, filled up to the slider level. Running an effect: many colours.
    const background = reporting ? colors.container : active && !effect ? mix(colors.container, theme.colors.tile, 0.45) : theme.colors.tile;
    const color = (active && !effect) || reporting ? colors.on_container : theme.colors.onSurface;
    const shows_fill = active || slide.level !== null;

    return (
        <TileFrame
            shape={shape}
            gesture={gesture}
            pressed_style={pressed_style}
            label={label}
            background={background}
            color={color}
            icon={icon_name(device_type.icon)}
            icon_color={active || reporting ? colors.solid : color}
            name={device.name}
            caption={status}
            dimmed={!device.is_online}
            on_layout={(event) => set_size({ width: event.nativeEvent.layout.width, height: event.nativeEvent.layout.height })}
            underlay={
                <LevelFill
                    size={size}
                    fraction={shows_fill ? fill_fraction({ device, slider, active, level: slide.level }) : 0}
                    sliding={slide.level !== null}
                    color={colors.container}
                    effect={Boolean(effect && active)}
                />
            }
            corner={switchable ? <CornerButton icon="expand-more" label={`Open ${device.name} controls`} on_press={open} /> : null}
        />
    );
}

export default memo(DeviceTile);

// A sideways drag across the tile sets its slider level, from where it is, or
// from the bottom while the device is off. Like a dimmer: moving it switches
// the device on, and all the way down switches it off. Up and down is left to
// the page, so it still scrolls. { gesture, level }: the level being dragged
// to, null while there's no drag.
function use_slide({ device, abilities, slider, active, enabled, width }) {
    const [level, set_level] = useState(null);
    const drag = useRef(null);

    const gesture = usePanGesture({
        enabled,
        runOnJS: true,
        activeOffsetX: [-SLIDE_START, SLIDE_START],
        failOffsetY: [-SLIDE_START, SLIDE_START],
        onActivate: () => {
            const { min = 0, max = 100 } = slider;

            drag.current = { start: active ? Number(device.state[slider.field] ?? max) : min, level: null };
            tick();
        },
        onUpdate: (event) => {
            if (!drag.current || !width) {
                return;
            }

            const { min = 0, max = 100 } = slider;
            const value = drag.current.start + (event.translationX / width) * (max - min);

            const level = Math.min(max, Math.max(min, Math.round(value)));

            // Each tenth of the way is felt, like a dimmer's notches
            tick_level(drag.current.level ?? drag.current.start, level, min, max);
            drag.current.level = level;
            set_level(level);
        },
        onDeactivate: (event) => {
            const dragged_to = drag.current?.level ?? null;

            drag.current = null;
            set_level(null);

            if (!event.canceled && dragged_to !== null) {
                use_devices.getState().set_state(device.uuid, slider_changes(device, abilities, slider, dragged_to));
            }
        },
    });

    return { gesture, level };
}

// How much of the tile the fill covers, from 0 to 1: all of it for an active
// device without a slider
function fill_fraction({ device, slider, active, level }) {
    if (!slider) {
        return active ? 1 : 0;
    }

    const { min = 0, max = 100 } = slider;
    const value = level ?? (active ? Number(device.state[slider.field] ?? max) : min);

    return (value - min) / (max - min);
}

// The tile's second line: the level being dragged to, what a sensor reads,
// "On · 70%" for a dimmed device, "Rainbow · 70%" while it runs an effect, or
// what status_text says
function tile_status({ device, abilities, device_type, slider, on, effect, reporting, readings, level }) {
    const unit = slider?.control.unit ?? '';

    if (level !== null) {
        return `${level}${unit}`;
    }

    if (reporting) {
        return readings.map(reading_text).join(' · ');
    }

    const state_word = effect?.label ?? 'On';

    if (on && slider && device.state[slider.field] !== undefined) {
        return `${state_word} · ${device.state[slider.field]}${unit}`;
    }

    if (on && effect) {
        return effect.label;
    }

    return status_text(device, abilities) || device_type.name;
}

// The fill from the left up to the level, sliding to a new level, and
// following the finger at once while it drags. A light running an effect is
// filled with its colours, spanning the whole tile so they line up with the
// dimmer ones behind.
function LevelFill({ size, fraction, sliding, color, effect }) {
    // How much of the tile is filled, from 0 to 1. It starts where the device
    // is, so the fill is there as soon as the tile is, without growing in.
    const amount = useSharedValue(fraction);

    useEffect(() => {
        amount.value = sliding ? fraction : withTiming(fraction, { duration: 250, easing: Easing.bezier(0.2, 0, 0, 1) });
    }, [amount, fraction, sliding]);

    // A share of the tile's width, so it never waits for the tile to be measured
    const fill_style = useAnimatedStyle(() => ({ width: `${amount.value * 100}%` }));

    // A new colour fades in, as the tile's own does
    const fill_fade = use_fade({ backgroundColor: effect ? 'transparent' : color });

    return (
        <View style={styles.underlay}>
            {effect ? <Spectrum amount={0.14} /> : null}

            <Animated.View style={[styles.fill, fill_fade, fill_style]}>
                {effect ? <Spectrum amount={0.3} width={size.width} /> : null}
            </Animated.View>
        </View>
    );
}

const styles = StyleSheet.create({
    underlay: {
        ...StyleSheet.absoluteFill,
        pointerEvents: 'none',
    },
    fill: {
        position: 'absolute',
        top: 0,
        bottom: 0,
        left: 0,
        overflow: 'hidden',
    },
});
