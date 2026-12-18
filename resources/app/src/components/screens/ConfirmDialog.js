// Asks before something that can't be taken back, e.g. restarting a board,
// deleting a room or signing out. Confirmed, the dialog closes and on_confirm()
// runs. It keeps its words while it fades out, once what it asked about is gone.
import { useRef } from 'react';
import { Dialog, Portal, Text, useTheme } from 'react-native-paper';
import { Button } from '@/components/touchables';

export default function ConfirmDialog({ visible, title, message, confirm_label, danger = false, on_confirm, on_dismiss }) {
    const theme = useTheme();

    // The words last shown, for while it closes
    const shown = useRef({ title, message, confirm_label });

    if (visible) {
        shown.current = { title, message, confirm_label };
    }

    const confirm = () => {
        on_dismiss();
        on_confirm();
    };

    return (
        <Portal>
            <Dialog visible={visible} onDismiss={on_dismiss}>
                <Dialog.Title>{shown.current.title}</Dialog.Title>
                {shown.current.message ? (
                    <Dialog.Content>
                        <Text variant="bodyMedium">{shown.current.message}</Text>
                    </Dialog.Content>
                ) : null}
                <Dialog.Actions>
                    <Button onPress={on_dismiss}>Cancel</Button>
                    <Button
                        mode="contained"
                        buttonColor={danger ? theme.colors.error : undefined}
                        textColor={danger ? theme.colors.onError : undefined}
                        onPress={confirm}
                    >
                        {shown.current.confirm_label}
                    </Button>
                </Dialog.Actions>
            </Dialog>
        </Portal>
    );
}
