// The server's pushes over Laravel Reverb, so the stores keep up with what
// changes elsewhere without asking for it: the private channels of the user and
// of each of the user's homes, as the website follows them
// (resources/js/store/live.js). The app store decides what to follow.
import Echo from 'laravel-echo';
// pusher-js's React Native build hands the class over by name, { Pusher }, where
// the website's browser build makes it the default
import { Pusher } from 'pusher-js';
import { api } from '@/api';

let echo = null;
let socket_header = null;

// The names of the channels listened on
const followed = new Set();

// Opens the connection, once. on_reconnect runs each time the connection comes
// back after a drop, e.g. when the app comes back from the background, as what
// was pushed meanwhile is lost.
export function connect({ key, host, port, scheme }, on_reconnect) {
    if (echo) {
        return;
    }

    echo = new Echo({
        broadcaster: 'reverb',
        Pusher,
        key,
        wsHost: host,
        wsPort: port,
        wssPort: port,
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        // With the app's token: the server's /api/broadcasting/auth
        channelAuthorization: {
            customHandler: ({ socketId, channelName }, callback) => {
                api.post('broadcasting/auth', { socket_id: socketId, channel_name: channelName })
                    .then(({ data }) => callback(null, data))
                    .catch((error) => callback(error, null));
            },
        },
    });

    // The app already shows its own changes, so the server leaves them out
    socket_header = api.interceptors.request.use((config) => {
        const socket_id = echo?.socketId();

        if (socket_id) {
            config.headers['X-Socket-ID'] = socket_id;
        }

        return config;
    });

    // In a debug build, Metro's terminal shows where the connection is and why it failed
    if (__DEV__) {
        const connection = echo.connector.pusher.connection;

        connection.bind('state_change', ({ previous, current }) => console.log(`[live] ${previous} → ${current} (wss://${host}:${port})`));
        connection.bind('error', (error) => console.warn('[live] connection error', JSON.stringify(error?.error ?? error)));
    }

    let connected_before = false;

    echo.connector.pusher.connection.bind('connected', () => {
        if (connected_before) {
            on_reconnect();
        }

        connected_before = true;
    });
}

// Listens on exactly the given channels, and leaves the others. Each push goes
// to handlers[its name], e.g. handlers['device.state'](data).
export function follow(channel_names, handlers) {
    if (!echo) {
        return;
    }

    for (const name of followed) {
        if (!channel_names.includes(name)) {
            echo.leave(name);
            followed.delete(name);
        }
    }

    for (const name of channel_names) {
        if (followed.has(name)) {
            continue;
        }

        const channel = echo.private(name);

        // The server refused the channel, e.g. /api/broadcasting/auth failed
        if (__DEV__) {
            channel.error((error) => console.warn(`[live] couldn't listen on ${name}`, JSON.stringify(error)));
        }

        for (const [event, handler] of Object.entries(handlers)) {
            channel.listen(`.${event}`, handler);
        }

        followed.add(name);
    }
}

// On signing out
export function disconnect() {
    if (!echo) {
        return;
    }

    echo.disconnect();
    api.interceptors.request.eject(socket_header);
    followed.clear();
    echo = null;
}
