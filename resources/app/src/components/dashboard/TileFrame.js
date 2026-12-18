// The shape every dashboard tile has (the website's .device-tile), filling
// its place on the grid, with big rounded corners. How much it shows follows
// its size (tile_shape): two by two, its icon at the top and its name and a
// line under it at the bottom; a cell alone, its icon; a cell wide, its icon
// over its name; a cell tall, its icon beside its name; three cells tall or
// more, all of it bigger. The gestures are on all of it but the corner, which
// can hold a round button (`corner`) where it fits. `underlay` is drawn under
// the content, e.g. a device's level fill. Its colours fade to new ones, as
// when it's switched on.
import { StyleSheet, View } from 'react-native';
import { GestureDetector } from 'react-native-gesture-handler';
import Animated from 'react-native-reanimated';
import FadingIcon from '@/components/FadingIcon';
import { TILE_RADIUS } from '@/components/dashboard/grid';
import { use_fade } from '@/lib/fade';

// The shape of a tile w × h cells big: 'icon' (1 × 1), 'column' (a cell
// wide), 'row' (a cell tall, two wide), 'wide_row' (a cell tall, wider),
// 'tile' (two tall) or 'big' (taller)
export function tile_shape({ w, h }) {
    if (w === 1) {
        return h === 1 ? 'icon' : 'column';
    }

    if (h === 1) {
        return w === 2 ? 'row' : 'wide_row';
    }

    return h === 2 ? 'tile' : 'big';
}

// What each shape shows, and how big its icon is
const SHAPES = {
    icon: { text: false, corner: false, icon_size: 24 },
    column: { text: true, corner: false, icon_size: 24 },
    row: { text: true, corner: false, icon_size: 24 },
    wide_row: { text: true, corner: true, icon_size: 24 },
    tile: { text: true, corner: true, icon_size: 28 },
    big: { text: true, corner: true, icon_size: 36 },
};

// `icon` is a MaterialIcons name, or a node such as a spinner
export default function TileFrame({
    shape = 'tile',
    gesture,
    pressed_style,
    label,
    background,
    color,
    icon,
    icon_color,
    name,
    caption,
    dimmed = false,
    underlay = null,
    corner = null,
    on_layout,
}) {
    const tile_fade = use_fade({ backgroundColor: background });
    const text_fade = use_fade({ color });
    const { text, corner: has_corner, icon_size } = SHAPES[shape];
    const shows_corner = has_corner && Boolean(corner);

    return (
        <Animated.View style={[styles.tile, tile_fade, pressed_style]} onLayout={on_layout}>
            {underlay}

            <GestureDetector gesture={gesture}>
                <View
                    style={[styles.main, styles[`main_${shape}`], shows_corner && shape === 'wide_row' && styles.beside_corner, dimmed && styles.dimmed]}
                    accessible
                    accessibilityRole="button"
                    accessibilityLabel={label}
                >
                    {typeof icon === 'string' ? <FadingIcon name={icon} size={icon_size} color={icon_color ?? color} /> : icon}

                    {text ? (
                        <View style={styles[`text_${shape}`] ?? styles.text}>
                            <Animated.Text numberOfLines={1} style={[shape === 'big' ? styles.big_name : styles.name, text_fade]}>
                                {name}
                            </Animated.Text>
                            {caption ? (
                                <Animated.Text numberOfLines={1} style={[shape === 'big' ? styles.big_caption : styles.caption, text_fade]}>
                                    {caption}
                                </Animated.Text>
                            ) : null}
                        </View>
                    ) : null}
                </View>
            </GestureDetector>

            {shows_corner ? <View style={styles[`corner_${shape}`]}>{corner}</View> : null}
        </Animated.View>
    );
}

const styles = StyleSheet.create({
    tile: {
        flex: 1,
        borderRadius: TILE_RADIUS,
        overflow: 'hidden',
    },
    main: {
        flex: 1,
        alignItems: 'flex-start',
        justifyContent: 'space-between',
        gap: 12,
        padding: 16,
    },
    main_icon: {
        alignItems: 'center',
        justifyContent: 'center',
        padding: 0,
    },
    main_column: {
        gap: 8,
        padding: 12,
    },
    main_row: {
        flexDirection: 'row',
        alignItems: 'center',
        justifyContent: 'flex-start',
        paddingVertical: 0,
    },
    main_wide_row: {
        flexDirection: 'row',
        alignItems: 'center',
        justifyContent: 'flex-start',
        paddingVertical: 0,
    },
    main_big: {
        padding: 20,
    },
    // Clear of the round button at its end
    beside_corner: {
        paddingRight: 60,
    },
    dimmed: {
        opacity: 0.45,
    },
    text: {
        alignSelf: 'stretch',
    },
    text_row: {
        flex: 1,
        minWidth: 0,
    },
    text_wide_row: {
        flex: 1,
        minWidth: 0,
    },
    name: {
        fontSize: 15,
        fontWeight: '500',
        lineHeight: 20,
    },
    caption: {
        marginTop: 2,
        fontSize: 13,
        fontWeight: '500',
        lineHeight: 18,
        opacity: 0.8,
    },
    big_name: {
        fontSize: 18,
        fontWeight: '500',
        lineHeight: 24,
    },
    big_caption: {
        marginTop: 2,
        fontSize: 15,
        fontWeight: '500',
        lineHeight: 20,
        opacity: 0.8,
    },
    corner_tile: {
        position: 'absolute',
        top: 12,
        right: 12,
    },
    corner_big: {
        position: 'absolute',
        top: 16,
        right: 16,
    },
    // Halfway down, and a touch above or below its button goes to the tile
    corner_wide_row: {
        position: 'absolute',
        top: 0,
        bottom: 0,
        right: 12,
        justifyContent: 'center',
        pointerEvents: 'box-none',
    },
});
