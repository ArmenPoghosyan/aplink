// Loading a feed that its store fetches a page at a time, such as a home's
// activity or an automation's runs: anew when it's shown, on pull to refresh,
// and its next page at its end. `fetch(key)` and `fetch_more(key)` are the
// store's; a failure tells the user `failure`.
//
//   const { loading, refreshing, loading_more, load, refresh, load_more } =
//       use_paged({ key: home_uuid, fetch, fetch_more, has_more, failure: "Couldn't load the activity." });
import { useCallback, useRef, useState } from 'react';
import { notify } from '@/store/notices';

export function use_paged({ key, fetch, fetch_more, has_more, failure }) {
    const [loading, set_loading] = useState(false);
    const [refreshing, set_refreshing] = useState(false);
    const [loading_more, set_loading_more] = useState(false);

    // A page is asked for once, however often the end is reached meanwhile
    const more_on_its_way = useRef(false);

    // Runs action(key), with set_busy(true) while it's on its way
    const run = useCallback(
        async (action, set_busy) => {
            if (!key) {
                return;
            }

            set_busy(true);

            try {
                await action(key);
            } catch {
                notify(failure, 'negative');
            } finally {
                set_busy(false);
            }
        },
        [key, failure],
    );

    // The newest page, in place of what was fetched before
    const load = useCallback(() => run(fetch, set_loading), [run, fetch]);

    // The same, pulled down for
    const refresh = useCallback(() => run(fetch, set_refreshing), [run, fetch]);

    // The page after those fetched, if there is one
    const load_more = useCallback(async () => {
        if (!has_more || more_on_its_way.current) {
            return;
        }

        more_on_its_way.current = true;
        await run(fetch_more, set_loading_more);
        more_on_its_way.current = false;
    }, [run, fetch_more, has_more]);

    return { loading, refreshing, loading_more, load, refresh, load_more };
}
