const pluralize = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

// A home in a line, e.g. "3 rooms · 12 devices · 1 offline", from its counts
// in the homes store
export function home_summary(counts) {
    return [
        pluralize(counts.rooms, 'room'),
        pluralize(counts.devices, 'device'),
        counts.offline ? `${counts.offline} offline` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}
