// A device's settings, for the people who manage its home: its name, its
// colour and its room, then the board that drives it. A room or a colour
// takes effect as soon as it's picked, the name once it's typed. Opened with
// key={device.uuid}, so another device starts with its own values.
import { useMemo, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { Pressable } from '@/components/touchables';
import { HelperText, Text, TextInput, useTheme } from 'react-native-paper';
import { MaterialIcons } from '@expo/vector-icons';
import { error_message, form_errors } from '@/api';
import { tone_of } from '@/lib/devices';
import { icon_name } from '@/lib/icons';
import { use_catalog } from '@/store/catalog';
import { use_devices } from '@/store/devices';
import { use_rooms_of } from '@/store/homes';
import { notify } from '@/store/notices';
import { tone } from '@/theme';
import BoardBox from '@/components/device/BoardBox';
import { card_color, material_icon } from '@/components/device/look';

const tone_name = (name) => name.charAt(0).toUpperCase() + name.slice(1);

export default function DeviceSettings({
    device,
    device_type,
    // Whether it has a colour of its own: a light that has one is shown in it instead
    has_color,
    // The device's colours, for when it's shown in its light's colour
    colors,
    on_open_device,
}) {
    const theme = useTheme();
    const tones = use_catalog((state) => state.tones);
    const rooms = use_rooms_of(device.home_uuid);

    const [form, set_form] = useState({ name: device.name, room_uuid: device.room_uuid, tone: device.tone });

    // What the server refused, by field
    const [errors, set_errors] = useState({});

    // The panel shows a picked colour straight away, before the server has it
    const picked_colors = has_color ? colors : tone(theme, tone_of(form, device_type));

    // Each change is sent on its own and resolves to whether it was saved. A
    // picked room or colour the server refuses goes back to the device's own; a
    // typed name stays to be corrected.
    const save = async (changes) => {
        set_form((current) => ({ ...current, ...changes }));

        try {
            await use_devices.getState().update(device.uuid, changes);
            set_errors({});

            return true;
        } catch (error) {
            const refused = form_errors(error);

            set_errors(refused);

            if (!Object.keys(refused).length) {
                notify(error_message(error, "Couldn't save the changes."), 'negative');
            }

            const picked = Object.keys(changes).filter((field) => field !== 'name');
            set_form((current) => ({ ...current, ...Object.fromEntries(picked.map((field) => [field, device[field]])) }));

            return false;
        }
    };

    const name_changed = form.name.trim() !== device.name;

    const save_name = async () => {
        // Typed back to the saved name, there is nothing wrong with it
        if (!name_changed) {
            set_errors((current) => ({ ...current, name: undefined }));
            return;
        }

        if (await save({ name: form.name.trim() })) {
            notify('Name saved.');
        }
    };

    const room_options = [{ label: 'Not in a room', value: null }, ...rooms.map((room) => ({ label: room.name, value: room.uuid }))];

    return (
        <ScrollView contentContainerStyle={styles.settings} keyboardShouldPersistTaps="handled">
            <Section title="Name" error={errors.name}>
                <TextInput
                    mode="flat"
                    value={form.name}
                    onChangeText={(name) => set_form((current) => ({ ...current, name }))}
                    onBlur={save_name}
                    onSubmitEditing={save_name}
                    maxLength={255}
                    accessibilityLabel="Name"
                    error={Boolean(errors.name)}
                    underlineColor="transparent"
                    activeUnderlineColor="transparent"
                    style={[styles.name, { backgroundColor: card_color(theme) }]}
                    right={name_changed ? <TextInput.Icon icon={material_icon('check')} onPress={save_name} accessibilityLabel="Save the name" /> : null}
                />
            </Section>

            {!has_color && (
                <Section title="Colour" error={errors.tone}>
                    <View style={styles.swatches} accessibilityRole="radiogroup" accessibilityLabel="Colour">
                        {tones.map((name) => (
                            <ToneSwatch key={name} name={name} picked={name === tone_of(form, device_type)} on_pick={() => save({ tone: name })} />
                        ))}
                    </View>
                </Section>
            )}

            <Section title="Room" error={errors.room_uuid}>
                <View style={[styles.list, { backgroundColor: card_color(theme) }]} accessibilityRole="radiogroup" accessibilityLabel="Room">
                    {room_options.map((option) => (
                        <ListRow
                            key={option.value ?? 'none'}
                            icon={option.value === null ? 'block' : 'meeting-room'}
                            label={option.label}
                            picked={option.value === form.room_uuid}
                            colors={picked_colors}
                            on_press={() => save({ room_uuid: option.value })}
                        />
                    ))}
                </View>
            </Section>

            <Section title="Board">
                <BoardBox board={device.board} is_online={device.is_online} />
            </Section>

            <BoardDevices device={device} on_open_device={on_open_device} />
        </ScrollView>
    );
}

// A labelled part of the settings, with what the server refused under it
function Section({ title, error = null, children }) {
    const theme = useTheme();

    return (
        <View>
            <Text variant="titleSmall" style={[styles.title, { color: theme.colors.onSurfaceVariant }]}>
                {title}
            </Text>
            {children}
            {error && (
                <HelperText type="error" visible>
                    {error}
                </HelperText>
            )}
        </View>
    );
}

// A colour family to show the device in: a soft pastel, ringed when it's picked
function ToneSwatch({ name, picked, on_pick }) {
    const theme = useTheme();
    const colors = tone(theme, name);
    const ring = picked ? { boxShadow: `0 0 0 3px ${theme.colors.background}, 0 0 0 5px ${colors.solid}` } : null;

    return (
        <Pressable
            onPress={on_pick}
            accessibilityRole="radio"
            accessibilityLabel={tone_name(name)}
            accessibilityState={{ checked: picked }}
            style={[styles.swatch, { backgroundColor: theme.dark ? colors.solid : colors.container }, ring]}
        >
            {picked && <MaterialIcons name="check" size={20} color={theme.dark ? colors.on_solid : colors.on_container} />}
        </Pressable>
    );
}

// A row of a list to pick from, tinted in the device's colours when it's the picked one
function ListRow({ icon, label, picked = false, colors, on_press, trailing_icon = null }) {
    const theme = useTheme();

    return (
        <Pressable
            onPress={on_press}
            accessibilityRole={trailing_icon ? 'button' : 'radio'}
            accessibilityState={trailing_icon ? undefined : { checked: picked }}
            style={({ pressed }) => [
                styles.row,
                picked && { backgroundColor: colors.container },
                pressed && !picked && { backgroundColor: theme.colors.surfaceContainerHighest },
            ]}
        >
            {typeof icon === 'string' ? (
                <MaterialIcons name={icon} size={22} color={picked ? colors.solid : theme.colors.onSurfaceVariant} />
            ) : (
                icon
            )}
            <Text
                variant="bodyLarge"
                numberOfLines={1}
                style={[styles.row_label, picked && { color: colors.on_container, fontWeight: '500' }]}
            >
                {label}
            </Text>
            {(picked || trailing_icon) && (
                <MaterialIcons name={trailing_icon ?? 'check'} size={22} color={picked ? colors.solid : theme.colors.onSurfaceVariant} />
            )}
        </Pressable>
    );
}

// The other devices driven by the same board, to open from here
function BoardDevices({ device, on_open_device }) {
    const theme = useTheme();
    const devices = use_devices((state) => state.devices);
    const type_of = use_catalog((state) => state.type_of);

    const others = useMemo(
        () => devices.filter((other) => other.board.uuid === device.board.uuid && other.uuid !== device.uuid),
        [devices, device],
    );

    if (!others.length) {
        return null;
    }

    return (
        <Section title="Also on this board">
            <View style={[styles.list, { backgroundColor: card_color(theme) }]}>
                {others.map((other) => {
                    const other_type = type_of(other);
                    const other_colors = tone(theme, tone_of(other, other_type));

                    return (
                        <ListRow
                            key={other.uuid}
                            icon={<DeviceIcon icon={other_type.icon} colors={other_colors} />}
                            label={other.name}
                            trailing_icon="chevron-right"
                            on_press={() => on_open_device(other.uuid)}
                        />
                    );
                })}
            </View>
        </Section>
    );
}

// A device's type icon on its colour family
function DeviceIcon({ icon, colors }) {
    return (
        <View style={[styles.device_icon, { backgroundColor: colors.container }]}>
            <MaterialIcons name={icon_name(icon)} size={20} color={colors.on_container} />
        </View>
    );
}

const styles = StyleSheet.create({
    settings: {
        gap: 28,
        paddingHorizontal: 24,
        paddingTop: 16,
        paddingBottom: 32,
    },
    title: {
        marginBottom: 10,
        marginLeft: 4,
    },
    name: {
        height: 56,
        borderRadius: 16,
        borderTopLeftRadius: 16,
        borderTopRightRadius: 16,
        fontSize: 16,
        fontWeight: '500',
    },
    swatches: {
        flexDirection: 'row',
        justifyContent: 'space-between',
        gap: 10,
        paddingHorizontal: 4,
    },
    swatch: {
        flex: 1,
        aspectRatio: 1,
        maxWidth: 48,
        alignItems: 'center',
        justifyContent: 'center',
        borderRadius: 999,
    },
    list: {
        gap: 2,
        padding: 6,
        borderRadius: 24,
    },
    row: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 14,
        minHeight: 52,
        paddingHorizontal: 14,
        borderRadius: 18,
    },
    row_label: {
        flex: 1,
    },
    device_icon: {
        alignItems: 'center',
        justifyContent: 'center',
        width: 36,
        height: 36,
        marginLeft: -4,
        borderRadius: 18,
    },
});
