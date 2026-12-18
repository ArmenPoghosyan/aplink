// A scene as a tile among the devices on the dashboard, as big as a device's
// (the website's Components/Scenes/SceneTile.vue): tapping it sets the scene,
// running its board as the devices are now. While its Sleeps or Loops are at
// work, it's tinted and has a Stop, which puts its devices back as they were.
// Holding it still picks it up to move it, for those who arrange the home.
import { memo, useState } from 'react';
import { ActivityIndicator, useTheme } from 'react-native-paper';
import { error_message } from '@/api';
import CornerButton from '@/components/dashboard/CornerButton';
import TileFrame from '@/components/dashboard/TileFrame';
import { use_tile_gestures } from '@/components/dashboard/use_tile_gestures';
import { mix } from '@/lib/devices';
import { is_at_work, use_automations } from '@/store/automations';
import { notify } from '@/store/notices';
import { tone } from '@/theme';

function SceneTile({ scene, shape }) {
    const theme = useTheme();
    const amber = tone(theme, 'amber');

    // While it's being set, for the spinner, and while it's being stopped
    const [setting, set_setting] = useState(false);
    const [stopping, set_stopping] = useState(false);

    const at_work = is_at_work(scene);
    const busy = setting || at_work;

    const set_scene = async () => {
        if (setting) {
            return;
        }

        set_setting(true);

        try {
            await use_automations.getState().run(scene.uuid);
            notify(`${scene.name} is set.`);
        } catch (error) {
            notify(error_message(error, `Couldn't set ${scene.name}. Try again.`), 'negative');
        } finally {
            set_setting(false);
        }
    };

    const stop = async () => {
        set_stopping(true);

        try {
            await use_automations.getState().stop(scene.uuid);
            notify(`${scene.name} stopped. Its devices are back as they were.`);
        } catch (error) {
            notify(error_message(error, `Couldn't stop ${scene.name}. Try again.`), 'negative');
        } finally {
            set_stopping(false);
        }
    };

    const { gesture, pressed_style } = use_tile_gestures({ on_tap: set_scene });

    return (
        <TileFrame
            shape={shape}
            gesture={gesture}
            pressed_style={pressed_style}
            label={`Set ${scene.name}`}
            background={busy ? mix(amber.container, theme.colors.tile, 0.45) : theme.colors.tile}
            color={busy ? amber.on_container : theme.colors.onSurface}
            icon={setting ? <ActivityIndicator size={26} color={amber.solid} /> : 'auto-awesome'}
            icon_color={amber.solid}
            name={scene.name}
            corner={
                at_work ? (
                    <CornerButton
                        icon="stop"
                        label={`Stop ${scene.name}, and put its devices back as they were`}
                        loading={stopping}
                        disabled={stopping}
                        on_press={stop}
                    />
                ) : null
            }
        />
    );
}

export default memo(SceneTile);
