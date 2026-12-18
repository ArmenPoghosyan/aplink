// How big a tile is on its grid (lib/tile_layout.js), for those who arrange
// the home: they hold the tile still and let go, without moving it (the
// website's Components/Homes/TileSizeDialog.vue). Cells laid out as the
// grid's show its size, and tapping one makes the tile that many cells wide
// and tall at once, for everyone in the home. A device's controls open from
// here, as holding its tile doesn't open them for them.
//
// Open while `tile` is given, `place` ({ w, h }) cells big; it keeps them
// while it fades out. `on_size(w, h)` sets the size, and `on_open` opens a
// device's controls.
import { useRef } from 'react';
import { StyleSheet, View } from 'react-native';
import { Dialog, Portal, Text, useTheme } from 'react-native-paper';
import { Button, Pressable } from '@/components/touchables';
import { COLUMNS, MAX_HEIGHT } from '@/lib/tile_layout';

const CELL = 44;
const CELL_GAP = 6;

const COLUMN_INDEXES = [...Array(COLUMNS).keys()];
const ROW_INDEXES = [...Array(MAX_HEIGHT).keys()];

export default function TileSizeDialog({ tile, place, on_size, on_open, on_dismiss }) {
    const theme = useTheme();

    // The tile last shown, and its size, for while it closes
    const shown = useRef({ tile, place });

    if (tile && place) {
        shown.current = { tile, place };
    }

    const { tile: shown_tile, place: size } = shown.current;
    const is_device = Boolean(shown_tile && !shown_tile.is_scene && !shown_tile.is_group);

    const open = () => {
        on_dismiss();
        on_open(shown_tile.uuid);
    };

    return (
        <Portal>
            <Dialog visible={Boolean(tile && place)} onDismiss={on_dismiss}>
                <Dialog.Title numberOfLines={1}>{shown_tile?.name}</Dialog.Title>

                <Dialog.Content style={styles.content}>
                    <View style={styles.cells} accessibilityRole="radiogroup" accessibilityLabel="Tile size">
                        {ROW_INDEXES.map((row) => (
                            <View key={row} style={styles.row}>
                                {COLUMN_INDEXES.map((column) => {
                                    const inside = size && column < size.w && row < size.h;
                                    const chosen = size && column === size.w - 1 && row === size.h - 1;

                                    return (
                                        <Pressable
                                            key={column}
                                            accessibilityRole="radio"
                                            accessibilityState={{ checked: chosen }}
                                            accessibilityLabel={`${column + 1} wide, ${row + 1} tall`}
                                            onPress={() => on_size(column + 1, row + 1)}
                                            style={[
                                                styles.cell,
                                                { backgroundColor: inside ? theme.colors.primaryContainer : theme.colors.surfaceContainerHighest },
                                                chosen && { borderColor: theme.colors.primary },
                                            ]}
                                        />
                                    );
                                })}
                            </View>
                        ))}
                    </View>

                    <Text variant="titleMedium">{size ? `${size.w} × ${size.h}` : ''}</Text>
                    <Text variant="bodyMedium" style={[styles.hint, { color: theme.colors.onSurfaceVariant }]}>
                        Tap a cell to make the tile that many cells wide and tall.
                    </Text>
                </Dialog.Content>

                <Dialog.Actions>
                    {is_device ? <Button onPress={open}>Open controls</Button> : null}
                    <Button onPress={on_dismiss}>Done</Button>
                </Dialog.Actions>
            </Dialog>
        </Portal>
    );
}

const styles = StyleSheet.create({
    content: {
        alignItems: 'center',
        gap: 4,
    },
    cells: {
        gap: CELL_GAP,
        marginBottom: 16,
    },
    row: {
        flexDirection: 'row',
        gap: CELL_GAP,
    },
    cell: {
        width: CELL,
        height: CELL,
        borderRadius: 10,
        borderWidth: 2,
        borderColor: 'transparent',
    },
    hint: {
        textAlign: 'center',
    },
});
