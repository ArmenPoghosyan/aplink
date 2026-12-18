// A group's menu, for those who arrange the home (the website's
// Components/Groups/GroupMenu.vue): edit its name and what's in it on the
// group screen, move it to another room with what's in it, or delete it
import { useState } from 'react';
import { router } from 'expo-router';
import { IconButton, Menu } from '@/components/touchables';
import DeleteGroupDialog from '@/components/dashboard/DeleteGroupDialog';
import { material } from '@/components/dashboard/material';
import MoveGroupDialog from '@/components/dashboard/MoveGroupDialog';
import { use_rooms_of } from '@/store/homes';

export default function GroupMenu({ group }) {
    const rooms = use_rooms_of(group.home_uuid);
    const [open, set_open] = useState(false);

    // The dialog open: 'move', 'delete' or null
    const [dialog, set_dialog] = useState(null);

    // The menu closes before what was picked happens
    const pick = (action) => () => {
        set_open(false);
        action();
    };

    return (
        <>
            <Menu
                visible={open}
                onDismiss={() => set_open(false)}
                anchorPosition="bottom"
                anchor={<IconButton icon={material('more-vert')} accessibilityLabel={`${group.name} menu`} onPress={() => set_open(true)} />}
            >
                <Menu.Item leadingIcon={material('edit')} title="Edit group" onPress={pick(() => router.push(`/group/${group.uuid}`))} />
                {rooms.length ? (
                    <Menu.Item leadingIcon={material('meeting-room')} title="Move to a room" onPress={pick(() => set_dialog('move'))} />
                ) : null}
                <Menu.Item leadingIcon={material('delete')} title="Delete group" onPress={pick(() => set_dialog('delete'))} />
            </Menu>

            <MoveGroupDialog group={dialog === 'move' ? group : null} rooms={rooms} on_dismiss={() => set_dialog(null)} />
            <DeleteGroupDialog group={dialog === 'delete' ? group : null} on_dismiss={() => set_dialog(null)} />
        </>
    );
}
