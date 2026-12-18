// Short messages at the bottom of the screen, e.g. "Movie night is set." or
// "Couldn't reach Lamp." <Notices /> in the root layout shows them. A
// failure is felt as well as seen.
import { create } from 'zustand';
import { failure } from '@/lib/haptics';

export const use_notices = create((set) => ({
    // { message, type: 'info' | 'positive' | 'negative', key }
    notice: null,

    show(message, type = 'info') {
        if (type === 'negative') {
            failure();
        }

        set({ notice: { message, type, key: Date.now() } });
    },

    hide() {
        set({ notice: null });
    },
}));

export const notify = (message, type = 'info') => use_notices.getState().show(message, type);
