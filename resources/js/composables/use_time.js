// Relative times in words, e.g. "2 hours ago" or "yesterday"
const units = [
    ['year', 31536000],
    ['month', 2592000],
    ['week', 604800],
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
];

const relative_time = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });

// How long ago an ISO 8601 time was, in its largest whole unit
export function time_ago(iso) {
    const seconds = Math.round((Date.parse(iso) - Date.now()) / 1000);

    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) {
            return relative_time.format(Math.round(seconds / size), unit);
        }
    }

    return relative_time.format(seconds, 'second');
}

// Days and times as people here write them: "Wed 16 Dec", "14:32"
const day_format = new Intl.DateTimeFormat('en-GB', { weekday: 'short', day: 'numeric', month: 'short' });
const clock_format = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' });

// The day of an ISO 8601 time: "Today", "Yesterday" or e.g. "Wed 16 Dec"
export function day_text(iso) {
    const date = new Date(iso);
    const yesterday = new Date();
    yesterday.setDate(yesterday.getDate() - 1);

    if (date.toDateString() === new Date().toDateString()) {
        return 'Today';
    }

    return date.toDateString() === yesterday.toDateString() ? 'Yesterday' : day_format.format(date);
}

// The time of day of an ISO 8601 time, e.g. "14:32"
export const clock_text = (iso) => clock_format.format(new Date(iso));
