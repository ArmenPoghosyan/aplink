// The server's pushes over Laravel Reverb, so the stores keep up with what
// changes elsewhere without asking for it: the private channels of the user
// and of each of the user's homes. The app store decides what to follow.
import axios from 'axios';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

let echo = null;

// The names of the channels listened on
const followed = new Set();

// Opens the connection, once. on_reconnect runs each time the connection
// comes back after a drop, as what was pushed meanwhile is lost.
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
        // Through axios, which sends the session's CSRF token
        channelAuthorization: {
            customHandler: ({ socketId, channelName }, callback) => {
                axios
                    .post('/broadcasting/auth', { socket_id: socketId, channel_name: channelName })
                    .then(({ data }) => callback(null, data))
                    .catch((error) => callback(error, null));
            },
        },
        withoutInterceptors: true,
    });

    // The page that made a change already shows it, so the server leaves it out
    axios.interceptors.request.use((config) => {
        const socket_id = echo.socketId();

        if (socket_id) {
            config.headers['X-Socket-ID'] = socket_id;
        }

        return config;
    });

    let connected_before = false;

    echo.connector.pusher.connection.bind('connected', () => {
        if (connected_before) {
            on_reconnect();
        }

        connected_before = true;
    });
}

// Listens on one more channel while a page needs it, apart from those followed,
// e.g. an automation's board at work. Gives what stops listening.
export function listen(name, handlers) {
    if (!echo) {
        return () => {};
    }

    const channel = echo.private(name);

    for (const [event, handler] of Object.entries(handlers)) {
        channel.listen(`.${event}`, handler);
    }

    return () => echo.leave(name);
}

// Listens on exactly the given channels, and leaves the others. Each push
// goes to handlers[its name], e.g. handlers['device.state'](data).
export function follow(channel_names, handlers) {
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

        for (const [event, handler] of Object.entries(handlers)) {
            channel.listen(`.${event}`, handler);
        }

        followed.add(name);
    }
}
