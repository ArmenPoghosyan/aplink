// Short messages at the bottom of the screen, e.g. "Movie night is set." or
// "Couldn't reach Lamp." <Notices /> in the root layout shows them.
import { create } from 'zustand';

export const use_notices = create((set) => ({
    // { message, type: 'info' | 'positive' | 'negative', key }
    notice: null,

    show(message, type = 'info') {
        set({ notice: { message, type, key: Date.now() } });
    },

    hide() {
        set({ notice: null });
    },
}));

export const notify = (message, type = 'info') => use_notices.getState().show(message, type);
