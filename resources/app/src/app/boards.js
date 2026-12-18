// The user's boards: which are online, their details and commands, and the
// devices each one drives (the website's Pages/Boards/Index.vue)
import { useMemo, useState } from 'react';
import { ScrollView, StyleSheet } from 'react-native';
import { Text, useTheme } from 'react-native-paper';
import { SegmentedButtons } from '@/components/touchables';
import BoardCard from '@/components/screens/BoardCard';
import EmptyState from '@/components/screens/EmptyState';
import { in_a_line, pluralize } from '@/components/screens/words';
import { use_boards } from '@/store/boards';

// Which boards are shown
const FILTERS = [
    { value: 'all', label: 'All' },
    { value: 'online', label: 'Online' },
    { value: 'offline', label: 'Offline' },
];

export default function BoardsScreen() {
    const theme = useTheme();
    const boards = use_boards((state) => state.boards);
    const [filter, set_filter] = useState('all');

    const offline_count = boards.filter((board) => !board.is_online).length;
    const summary = in_a_line([pluralize(boards.length, 'board'), offline_count ? `${offline_count} offline` : null]);

    const shown_boards = useMemo(
        () => (filter === 'all' ? boards : boards.filter((board) => board.is_online === (filter === 'online'))),
        [boards, filter],
    );

    if (!boards.length) {
        return (
            <ScrollView contentContainerStyle={styles.page}>
                <EmptyState
                    icon="developer-board"
                    title="No boards yet"
                    text="A board appears here once it's linked to your account."
                />
            </ScrollView>
        );
    }

    return (
        <ScrollView contentContainerStyle={styles.page}>
            <Text variant="bodyMedium" style={[styles.summary, { color: theme.colors.onSurfaceVariant }]}>
                {summary}
            </Text>

            <SegmentedButtons value={filter} onValueChange={set_filter} buttons={FILTERS} style={styles.filters} />

            {shown_boards.map((board) => (
                <BoardCard key={board.uuid} board={board} />
            ))}

            {!shown_boards.length ? (
                <Text variant="bodyLarge" style={[styles.none, { color: theme.colors.onSurfaceVariant }]}>
                    No {filter} boards right now.
                </Text>
            ) : null}
        </ScrollView>
    );
}

const styles = StyleSheet.create({
    page: {
        gap: 12,
        padding: 16,
        paddingBottom: 32,
    },
    summary: {
        marginLeft: 4,
    },
    filters: {
        marginBottom: 8,
    },
    none: {
        padding: 16,
    },
});
