// The signed-in user, and loading the other stores. One request (/api/init)
// fills them all once the user is signed in. After that the server pushes what
// changes elsewhere (live.js): states set from Google Assistant, boards going
// offline, a room someone added. Nothing is asked for while the app is idle.
import { create } from 'zustand';
import { api } from '@/api';
import { connect, disconnect, follow } from '@/live';
import { use_auth } from '@/store/auth';
import { use_automations } from '@/store/automations';
import { use_boards } from '@/store/boards';
import { use_catalog } from '@/store/catalog';
import { use_devices } from '@/store/devices';
import { use_groups } from '@/store/groups';
import { use_homes } from '@/store/homes';
import { notify } from '@/store/notices';

const RETRY_AFTER_MS = 5000;

// Only the newest refresh fills the stores, should the answers come back out of order
let latest_refresh = 0;

export const use_app = create((set, get) => ({
    loaded: false,
    user: null,

    // Once signed in. Tries again until it gets through.
    async load() {
        if (get().loaded) {
            return;
        }

        try {
            await get().refresh();
        } catch (error) {
            if (error.response?.status === 401 || use_auth.getState().status !== 'signed_in') {
                return;
            }

            // In a debug build, Metro's terminal and the phone show why: what the server answered, or where the app failed
            if (__DEV__) {
                const answer = error.response && `HTTP ${error.response.status} ${JSON.stringify(error.response.data)?.slice(0, 300)}`;

                console.warn('[app] loading the homes failed:', answer ?? `${error.message}\n${error.stack}`);
            }

            notify("Couldn't load your homes. Trying again…", 'negative');
            setTimeout(() => get().load(), RETRY_AFTER_MS);
        }
    },

    // Fills every store with what the server has now, and listens for what changes in it
    async refresh() {
        const refresh = ++latest_refresh;
        const { data } = await api.get('init');

        if (refresh !== latest_refresh) {
            return;
        }

        use_catalog.getState().set(data);
        use_homes.getState().set(data);
        use_devices.getState().set_all(data.devices);
        use_boards.getState().set_all(data.boards);
        use_automations.getState().set_all(data.automations);
        use_groups.getState().set_all(data.groups);
        set({ user: data.user, loaded: true });

        get().listen(data);
    },

    // After a push about a change, or a reconnection that may have missed some
    async refresh_after_push() {
        try {
            await get().refresh();
        } catch {
            // The next push or reconnection tries again
        }
    },

    // The user's channel, and each home's
    listen({ user, homes, broadcasting }) {
        // The server broadcasts nothing
        if (!broadcasting) {
            return;
        }

        connect(broadcasting, () => get().refresh_after_push());

        follow([`users.${user.uuid}`, ...homes.map((home) => `homes.${home.uuid}`)], {
            'device.state': (push) => use_devices.getState().merge_state(push),
            'board.status': (push) => {
                use_devices.getState().set_board_status(push);
                use_boards.getState().set_status(push);
            },
            'data.changed': () => get().refresh_after_push(),
            // A scene's run: whether its Sleeps and Loops are at work
            'automation.ran': (push) => use_automations.getState().set_timers(push),
        });
    },

    // The server forgets the app's token, and the app what it showed
    async sign_out() {
        try {
            await api.delete('token');
        } catch {
            // Signed out on the phone all the same
        }

        disconnect();
        await use_auth.getState().clear();
        set({ loaded: false, user: null });
    },
}));
