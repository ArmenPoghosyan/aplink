// Asks before deleting a group (the website's Components/Groups/GroupMenu.vue,
// "Delete group"): its devices and scenes stay in the room, among the others.
// Open while `group` is given; it keeps it while it fades out. `on_deleted`
// is called once the group is gone.
import { useRef } from 'react';
import { Dialog, Portal, Text, useTheme } from 'react-native-paper';
import { Button } from '@/components/touchables';
import { use_groups } from '@/store/groups';
import { notify } from '@/store/notices';

export default function DeleteGroupDialog({ group, on_dismiss, on_deleted }) {
    const theme = useTheme();

    // The group last asked about, for while it closes
    const shown = useRef(group);

    if (group) {
        shown.current = group;
    }

    const remove = async () => {
        const deleted = shown.current;

        on_dismiss();

        try {
            await use_groups.getState().remove(deleted);
            notify(`${deleted.name} deleted.`);
            on_deleted?.();
        } catch {
            notify(`Couldn't delete ${deleted.name}. Try again.`, 'negative');
        }
    };

    return (
        <Portal>
            <Dialog visible={Boolean(group)} onDismiss={on_dismiss}>
                <Dialog.Title>Delete {shown.current?.name}?</Dialog.Title>
                <Dialog.Content>
                    <Text variant="bodyMedium">Its devices and scenes stay in the room, among the others.</Text>
                </Dialog.Content>
                <Dialog.Actions>
                    <Button onPress={on_dismiss}>Cancel</Button>
                    <Button mode="contained" buttonColor={theme.colors.error} textColor={theme.colors.onError} onPress={remove}>
                        Delete
                    </Button>
                </Dialog.Actions>
            </Dialog>
        </Portal>
    );
}
