import { Notify } from 'quasar';

// What a failed save tells a form: the first message of each field the server
// refused, e.g. { name: 'The name field is required.' }. Anything else, like
// a lost connection, is shown as a notification.
export function form_errors(error) {
    if (error.response?.status === 422) {
        return Object.fromEntries(
            Object.entries(error.response.data.errors ?? {}).map(([field, messages]) => [field, messages[0]]),
        );
    }

    Notify.create({ type: 'negative', message: error.response?.data?.message ?? "Couldn't save. Try again." });

    return {};
}
