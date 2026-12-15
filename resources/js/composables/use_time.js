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
