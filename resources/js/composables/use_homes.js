const pluralize = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

// A home in a line, e.g. "3 rooms · 12 devices · 1 offline", from the counts
// the server sends with each of the user's homes
export function home_summary(home) {
    return [
        pluralize(home.rooms_count, 'room'),
        pluralize(home.devices_count, 'device'),
        home.offline_devices_count ? `${home.offline_devices_count} offline` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}
