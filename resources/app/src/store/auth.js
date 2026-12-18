// Signing in. The app never sees the password: it asks the server for a code,
// opens the website, where the user signs in and approves that code, and is
// then given a token for the API (OAuth's device flow, with Passport). The
// tokens are kept in the phone's secure store.
import axios from 'axios';
import * as SecureStore from 'expo-secure-store';
import { create } from 'zustand';
import { CLIENT_ID, SERVER } from '@/config';

const TOKENS_KEY = 'aplink.tokens';

// What the server says when the code isn't approved yet, or was turned down
const WAITING = ['authorization_pending', 'slow_down'];

const wait = (seconds) => new Promise((resolve) => setTimeout(resolve, seconds * 1000));

// The token endpoint, with the app's client id
const request_token = async (fields) => {
    const { data } = await axios.post(`${SERVER}/oauth/token`, { client_id: CLIENT_ID, ...fields });

    return data;
};

// The renewal on its way, if any
let renewing = null;

export const use_auth = create((set, get) => ({
    // loading until the stored tokens are read, then signed_in or signed_out
    status: 'loading',
    access_token: null,
    refresh_token: null,

    // When the app starts
    async restore() {
        const stored = await SecureStore.getItemAsync(TOKENS_KEY);
        const tokens = stored ? JSON.parse(stored) : null;

        set({
            status: tokens ? 'signed_in' : 'signed_out',
            access_token: tokens?.access_token ?? null,
            refresh_token: tokens?.refresh_token ?? null,
        });
    },

    // From the token endpoint: { access_token, refresh_token }
    async save({ access_token, refresh_token }) {
        await SecureStore.setItemAsync(TOKENS_KEY, JSON.stringify({ access_token, refresh_token }));

        set({ status: 'signed_in', access_token, refresh_token });
    },

    // Forgets the tokens; the server is told by the app store's sign_out
    async clear() {
        await SecureStore.deleteItemAsync(TOKENS_KEY);

        set({ status: 'signed_out', access_token: null, refresh_token: null });
    },

    // A new token for one that has run out. Resolves to whether it worked.
    // Requests that fail at the same time share one renewal.
    renew() {
        if (!renewing) {
            renewing = request_token({ grant_type: 'refresh_token', refresh_token: get().refresh_token, scope: 'app' })
                .then(async (tokens) => {
                    await get().save(tokens);

                    return true;
                })
                .catch(() => false)
                .finally(() => (renewing = null));
        }

        return renewing;
    },
}));

// Asks the server for a code to approve on the website. Resolves to
// { user_code, url, device_code, interval, expires_at }: `url` opens the
// website with the code filled in.
export async function request_code() {
    const { data } = await axios.post(`${SERVER}/oauth/device/code`, { client_id: CLIENT_ID, scope: 'app' });

    return {
        user_code: data.user_code,
        url: data.verification_uri_complete,
        device_code: data.device_code,
        interval: data.interval ?? 5,
        expires_at: Date.now() + data.expires_in * 1000,
    };
}

// Asks every few seconds whether the code has been approved. Resolves once it
// is, signed in, or to false once `is_cancelled()`; throws with a message for
// the user when the code is turned down or runs out.
export async function wait_for_approval(code, is_cancelled) {
    let interval = code.interval;

    while (Date.now() < code.expires_at) {
        await wait(interval);

        if (is_cancelled()) {
            return false;
        }

        try {
            const tokens = await request_token({
                grant_type: 'urn:ietf:params:oauth:grant-type:device_code',
                device_code: code.device_code,
            });

            await use_auth.getState().save(tokens);

            return true;
        } catch (error) {
            const reason = error.response?.data?.error;

            if (reason === 'slow_down') {
                interval += 5;
            } else if (!WAITING.includes(reason)) {
                throw new Error(reason === 'access_denied' ? 'The app was turned down on the website.' : "Couldn't sign in. Try again.");
            }
        }
    }

    throw new Error('The code ran out. Try again.');
}
