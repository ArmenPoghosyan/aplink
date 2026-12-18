// Moves a group, with what's in it, to another room or out of the rooms (the
// website's Components/Groups/GroupMenu.vue, "Move to a room"). Open while
// `group` is given; it keeps it while it fades out.
import { useEffect, useRef, useState } from 'react';
import { ScrollView, StyleSheet } from 'react-native';
import { Dialog, Portal, Text } from 'react-native-paper';
import { Button, RadioButton } from '@/components/touchables';
import { use_groups } from '@/store/groups';
import { notify } from '@/store/notices';

// The radio buttons can't hold null, so no room is ''
const NO_ROOM = '';

export default function MoveGroupDialog({ group, rooms, on_dismiss }) {
    // The group last asked about, for while it closes
    const shown = useRef(group);

    if (group) {
        shown.current = group;
    }

    const [room_uuid, set_room_uuid] = useState(NO_ROOM);

    // Each time it opens, at the room the group is in now
    useEffect(() => {
        if (group) {
            set_room_uuid(group.room_uuid ?? NO_ROOM);
        }
    }, [group]);

    const move = async () => {
        const moved = shown.current;
        const to = room_uuid || null;

        on_dismiss();

        if (to === moved.room_uuid) {
            return;
        }

        try {
            await use_groups.getState().update(moved.uuid, { room_uuid: to });
        } catch {
            notify(`Couldn't move ${moved.name}. Try again.`, 'negative');
        }
    };

    return (
        <Portal>
            <Dialog visible={Boolean(group)} onDismiss={on_dismiss}>
                <Dialog.Title>Move {shown.current?.name}</Dialog.Title>
                <Dialog.Content>
                    <Text variant="bodyMedium">The room it is shown in, with what is in it</Text>
                </Dialog.Content>
                <Dialog.ScrollArea>
                    <ScrollView style={styles.rooms}>
                        <RadioButton.Group value={room_uuid} onValueChange={set_room_uuid}>
                            {rooms.map((room) => (
                                <RadioButton.Item key={room.uuid} mode="android" label={room.name} value={room.uuid} />
                            ))}
                            <RadioButton.Item mode="android" label="Not in a room" value={NO_ROOM} />
                        </RadioButton.Group>
                    </ScrollView>
                </Dialog.ScrollArea>
                <Dialog.Actions>
                    <Button onPress={on_dismiss}>Cancel</Button>
                    <Button mode="contained" onPress={move}>
                        Move
                    </Button>
                </Dialog.Actions>
            </Dialog>
        </Portal>
    );
}

const styles = StyleSheet.create({
    rooms: {
        maxHeight: 320,
    },
});
