// What the dashboard's tiles share, given by the Home tab: whether the user
// arranges the home, which groups are open, and moving tiles around
// (use_reorder.js). Kept apart from the drag going on, which changes as the
// finger moves, so that only the grids are drawn again then.
import { createContext, useContext } from 'react';

// { can_manage, open_groups: { uuid: true }, toggle_group(uuid), open_device(uuid), reorder }
export const DashboardContext = createContext(null);

export const use_dashboard = () => useContext(DashboardContext);

// The drag going on: { list, keys, key, merge_target, held }, null while there is none
export const DraggingContext = createContext(null);

export const use_dragging = () => useContext(DraggingContext);
