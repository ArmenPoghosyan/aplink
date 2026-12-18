// The server's API for the app (the server's routes/api.php): the same
// requests as the website makes, with the app's token. A token that has run
// out is renewed once and the request sent again; if that fails too, the app
// is signed out and shows the sign-in screen.
//
//   api.get('init'), api.patch(`devices/${uuid}/state`, { state: { on_off: true } })
import axios from 'axios';
import { SERVER } from '@/config';
import { use_auth } from '@/store/auth';

export const api = axios.create({
    baseURL: `${SERVER}/api/`,
    headers: { Accept: 'application/json' },
    timeout: 20000,
});

api.interceptors.request.use((config) => {
    const token = use_auth.getState().access_token;

    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }

    return config;
});

api.interceptors.response.use(undefined, async (error) => {
    const config = error.config;

    if (error.response?.status !== 401 || !config || config.renewed) {
        throw error;
    }

    if (!(await use_auth.getState().renew())) {
        await use_auth.getState().clear();
        throw error;
    }

    return api({ ...config, renewed: true });
});

// What a failed request tells the user: the server's message, or `fallback`
export const error_message = (error, fallback) => error.response?.data?.message ?? fallback;

// What a failed save tells a form: the first message of each field the server
// refused, e.g. { name: 'The name field is required.' }. {} for other failures.
export function form_errors(error) {
    if (error.response?.status !== 422) {
        return {};
    }

    return Object.fromEntries(
        Object.entries(error.response.data.errors ?? {}).map(([field, messages]) => [field, messages[0]]),
    );
}
