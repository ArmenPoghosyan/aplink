// The tile being moved, drawn under the finger above the page (the website's
// .held-tile), as big as it is on its grid. It follows the finger on the UI
// thread. `held` is where the finger picked it up (use_reorder.js).
import { StyleSheet } from 'react-native';
import Animated, { useAnimatedStyle } from 'react-native-reanimated';
import { use_dashboard } from '@/components/dashboard/DashboardContext';
import DashboardTile from '@/components/dashboard/DashboardTile';
import { TILE_RADIUS } from '@/components/dashboard/grid';

export default function HeldTile({ tile, held }) {
    const { reorder } = use_dashboard();
    const { moved_x, moved_y } = reorder;

    const follow_finger = useAnimatedStyle(() => ({
        transform: [{ translateX: moved_x.value }, { translateY: moved_y.value }, { scale: 1.04 }],
    }));

    const at = { left: held.finger_x - held.offset_x, top: held.finger_y - held.offset_y, width: held.width, height: held.height };

    return (
        <Animated.View style={[styles.held, at, follow_finger]}>
            <DashboardTile tile={tile} place={held.place} />
        </Animated.View>
    );
}

const styles = StyleSheet.create({
    held: {
        position: 'absolute',
        borderRadius: TILE_RADIUS,
        boxShadow: '0 8px 24px rgba(0, 0, 0, 0.18), 0 2px 6px rgba(0, 0, 0, 0.12)',
        pointerEvents: 'none',
    },
});
