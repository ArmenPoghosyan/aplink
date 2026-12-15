import { onBeforeUnmount, watch } from 'vue';

// Lets the back button (the browser's, or a phone's back gesture) close what
// is open on the page, one level at a time, before it leaves the page.
// `depth` says how many levels are open now, e.g. 1 for a dialog and 2 for a
// view opened inside it, and `step_back` closes the deepest of them.
//
// Each open level gets an entry of its own in the browser's history, on the
// same URL. Back takes one off and calls `step_back`. Levels closed in any
// other way, like a close button, take theirs off too.
export function use_back_button(depth, step_back) {
    // The entries added for the open levels
    let added = 0;

    // Entries being taken off for levels that closed without the back button
    let taking_off = 0;

    watch(depth, (levels) => {
        if (levels > added) {
            for (; added < levels; added++) {
                // The page's own state goes along, so Inertia can still read the entry
                window.history.pushState(window.history.state, '');
            }
        } else if (levels < added) {
            taking_off++;
            window.history.go(levels - added);
            added = levels;
        }
    });

    // Whether this back was for one of the entries added here
    const on_back = () => {
        if (taking_off > 0) {
            taking_off--;
            return true;
        }

        if (added > 0) {
            added--;
            step_back();
            return true;
        }

        return false;
    };

    handlers.add(on_back);
    onBeforeUnmount(() => handlers.delete(on_back));
}

const handlers = new Set();

// Inertia loads the page again on back. Listeners on window run in the order
// they were added, so call this before createInertiaApp(): back then reaches
// the open levels first, and Inertia only when none of them took it.
export function listen_for_back_button() {
    window.addEventListener('popstate', (event) => {
        for (const handler of handlers) {
            if (handler()) {
                event.stopImmediatePropagation();
                return;
            }
        }
    });
}
