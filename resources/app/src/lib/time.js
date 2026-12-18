// Times in words, as the website writes them: "2 hours ago", "Yesterday",
// "Wed 16 Dec", "14:32". Written out by hand, as the phone's JavaScript engine
// may not have every Intl formatter.
const UNITS = [
    ['year', 31536000],
    ['month', 2592000],
    ['week', 604800],
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
];

const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const two_digits = (number) => String(number).padStart(2, '0');

// How long ago, or how far ahead, an ISO 8601 time is, in its largest whole unit
export function time_ago(iso) {
    const seconds = Math.round((Date.parse(iso) - Date.now()) / 1000);
    const past = seconds <= 0;

    for (const [unit, size] of UNITS) {
        const count = Math.round(Math.abs(seconds) / size);

        if (Math.abs(seconds) >= size) {
            if (unit === 'day' && count === 1) {
                return past ? 'yesterday' : 'tomorrow';
            }

            const amount = `${count} ${unit}${count === 1 ? '' : 's'}`;

            return past ? `${amount} ago` : `in ${amount}`;
        }
    }

    return past ? 'just now' : 'in a moment';
}

// The day of an ISO 8601 time: "Today", "Yesterday" or e.g. "Wed 16 Dec"
export function day_text(iso) {
    const date = new Date(iso);
    const yesterday = new Date();
    yesterday.setDate(yesterday.getDate() - 1);

    if (date.toDateString() === new Date().toDateString()) {
        return 'Today';
    }

    if (date.toDateString() === yesterday.toDateString()) {
        return 'Yesterday';
    }

    return `${DAYS[date.getDay()]} ${date.getDate()} ${MONTHS[date.getMonth()]}`;
}

// The time of day of an ISO 8601 time, e.g. "14:32"
export function clock_text(iso) {
    const date = new Date(iso);

    return `${two_digits(date.getHours())}:${two_digits(date.getMinutes())}`;
}
