// Every setting of a mode, e.g. all the effects of a light, as a list to search.
// The chosen one is ticked, and picking another applies it straight away. The
// list fills the screen under the search at a fixed height, so a search that
// leaves few results doesn't make it jump.
import { useMemo, useRef, useState } from 'react';
import { FlatList, StyleSheet, View } from 'react-native';
import { Pressable } from '@/components/touchables';
import { tick } from '@/lib/haptics';
import { Searchbar, Text, useTheme } from 'react-native-paper';
import { MaterialIcons } from '@expo/vector-icons';
import { material_icon } from '@/components/device/look';

const ROW = 52;
const GAP = 2;

export default function ModeList({
    // [{ value, label }], in order
    options,
    value,
    label,
    disabled = false,
    colors,
    on_change,
}) {
    const theme = useTheme();
    const [search, set_search] = useState('');

    const shown = useMemo(() => {
        const needle = search.trim().toLowerCase();

        return needle ? options.filter((option) => option.label.toLowerCase().includes(needle)) : options;
    }, [options, search]);

    const pick = (picked) => {
        if (picked !== value) {
            on_change(picked);
        }
    };

    // Opens on the chosen one, in the middle of the list
    const list = useRef(null);
    const opened = useRef(false);

    const scroll_to_chosen = ({ nativeEvent }) => {
        const index = options.findIndex((option) => option.value === value);

        if (opened.current || index === -1) {
            return;
        }

        opened.current = true;
        list.current?.scrollToOffset({
            offset: Math.max(0, index * (ROW + GAP) - (nativeEvent.layout.height - ROW) / 2),
            animated: false,
        });
    };

    const render_option = ({ item }) => {
        const selected = item.value === value;

        return (
            <Pressable
                haptic={tick}
                onPress={() => pick(item.value)}
                disabled={disabled}
                accessibilityRole="radio"
                accessibilityState={{ checked: selected, disabled }}
                style={({ pressed }) => [
                    styles.row,
                    selected && { backgroundColor: colors.container },
                    pressed && !selected && { backgroundColor: theme.colors.surfaceContainerHigh },
                    disabled && styles.disabled,
                ]}
            >
                <Text
                    variant="bodyLarge"
                    numberOfLines={1}
                    style={[styles.label, selected && { color: colors.on_container, fontWeight: '500' }]}
                >
                    {item.label}
                </Text>
                {selected && <MaterialIcons name="check" size={22} color={colors.solid} />}
            </Pressable>
        );
    };

    return (
        <View style={styles.mode_list}>
            <Searchbar
                value={search}
                onChangeText={set_search}
                placeholder="Search"
                icon={material_icon('search')}
                clearIcon={material_icon('close')}
                style={[styles.search, { backgroundColor: theme.colors.surfaceContainerHigh }]}
            />

            <FlatList
                ref={list}
                data={shown}
                keyExtractor={(option) => String(option.value)}
                renderItem={render_option}
                getItemLayout={(_, index) => ({ length: ROW + GAP, offset: index * (ROW + GAP), index })}
                ItemSeparatorComponent={Separator}
                ListEmptyComponent={
                    <Text variant="bodyMedium" style={[styles.empty, { color: theme.colors.onSurfaceVariant }]}>
                        Nothing matches
                    </Text>
                }
                onLayout={scroll_to_chosen}
                keyboardShouldPersistTaps="handled"
                keyboardDismissMode="on-drag"
                accessibilityRole="radiogroup"
                accessibilityLabel={label}
                style={styles.list}
                contentContainerStyle={styles.list_content}
            />
        </View>
    );
}

const Separator = () => <View style={{ height: GAP }} />;

const styles = StyleSheet.create({
    mode_list: {
        flex: 1,
    },
    search: {
        marginHorizontal: 24,
        marginTop: 8,
        marginBottom: 8,
    },
    list: {
        flex: 1,
    },
    list_content: {
        paddingHorizontal: 24,
        paddingBottom: 32,
    },
    row: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        height: ROW,
        paddingLeft: 20,
        paddingRight: 16,
        borderRadius: ROW / 2,
    },
    label: {
        flex: 1,
    },
    empty: {
        padding: 16,
    },
    disabled: {
        opacity: 0.5,
    },
});
