// A feed by day, newest first, such as the home's activity or an automation's
// runs: each day's heading over its entries, in one rounded block, the heading
// stuck to the top while its day scrolls by. Pulling it down fetches the
// newest; nearing its end fetches the next page.
//
// `days` is [{ day, entries }], each entry with a `key`. Until the feed is
// fetched (`days` null) it shows a spinner while `loading`; fetched and empty,
// `empty`.
import { useMemo } from 'react';
import { RefreshControl, SectionList, StyleSheet, View } from 'react-native';
import { ActivityIndicator, Text, useTheme } from 'react-native-paper';
import GroupedRow from '@/components/screens/GroupedRow';

export default function DayFeed({
    days,
    render_entry,
    header = null,
    empty = null,
    radius = 24,
    loading,
    refreshing,
    loading_more,
    on_refresh,
    on_end_reached,
}) {
    const theme = useTheme();

    // A day's name may come back a year later, so the sections are keyed by their place too
    const sections = useMemo(
        () => (days ?? []).map(({ day, entries }, index) => ({ key: `${index}-${day}`, day, data: entries })),
        [days],
    );

    // The spinner until the feed is fetched, then what an empty one says
    const nothing_yet = days ? empty : loading ? <ActivityIndicator style={styles.spinner} /> : null;

    return (
        <SectionList
            sections={sections}
            keyExtractor={(entry) => String(entry.key)}
            renderSectionHeader={({ section }) => (
                <View style={[styles.day, { backgroundColor: theme.colors.background }]}>
                    <Text variant="titleSmall" style={{ color: theme.colors.onSurfaceVariant }}>
                        {section.day}
                    </Text>
                </View>
            )}
            renderItem={({ item, index, section }) => (
                <GroupedRow first={index === 0} last={index === section.data.length - 1} radius={radius}>
                    {render_entry(item)}
                </GroupedRow>
            )}
            renderSectionFooter={() => <View style={styles.day_gap} />}
            stickySectionHeadersEnabled
            ListHeaderComponent={<View style={styles.top}>{header}</View>}
            ListEmptyComponent={nothing_yet}
            ListFooterComponent={loading_more ? <ActivityIndicator style={styles.more} /> : <View style={styles.end} />}
            onEndReached={on_end_reached}
            onEndReachedThreshold={0.5}
            refreshControl={
                <RefreshControl
                    refreshing={refreshing}
                    onRefresh={on_refresh}
                    colors={[theme.colors.primary]}
                    tintColor={theme.colors.primary}
                    progressBackgroundColor={theme.colors.surfaceContainerHigh}
                />
            }
            contentContainerStyle={styles.content}
            style={{ backgroundColor: theme.colors.background }}
        />
    );
}

const styles = StyleSheet.create({
    content: {
        flexGrow: 1,
        paddingHorizontal: 16,
        paddingTop: 8,
    },
    // What's over the first day: the feed's header, if any, and its gap
    top: {
        paddingBottom: 14,
    },
    // A day's name on a slim band that sticks to the top while its entries
    // scroll by, hiding them under it; 20 over the name with the gap after the
    // day before it (day_gap), which isn't stuck with it
    day: {
        paddingTop: 6,
        paddingBottom: 8,
        paddingHorizontal: 4,
    },
    day_gap: {
        height: 14,
    },
    spinner: {
        marginTop: 64,
    },
    more: {
        marginVertical: 24,
    },
    // 24 under the last day, with its gap
    end: {
        height: 10,
    },
});
