// Running an automation or setting a scene, stopping a scene that's at work,
// and switching an automation on or off, with what the user is told (the
// website's Pages/Automations/Index.vue and composables/use_scenes.js).
//
//   const { running, run, stopping, stop, enabled, switch_on } = use_automation_actions(automation);
import { useState } from 'react';
import { error_message } from '@/api';
import { use_automations } from '@/store/automations';
import { notify } from '@/store/notices';

export function use_automation_actions(automation) {
    const [running, set_running] = useState(false);
    const [stopping, set_stopping] = useState(false);

    // The switch's new position while it's on its way, so it moves at once
    const [switching_to, set_switching_to] = useState(null);

    // Runs it by hand, or sets the scene, as the devices are now
    const run = async () => {
        set_running(true);

        try {
            await use_automations.getState().run(automation.uuid);
            notify(automation.is_scene ? `${automation.name} is set.` : `${automation.name} ran.`);
        } catch (error) {
            notify(error_message(error, `Couldn't run ${automation.name}. Try again.`), 'negative');
        } finally {
            set_running(false);
        }
    };

    // Stops the scene's Sleeps and Loops, and puts back the states it changed
    const stop = async () => {
        set_stopping(true);

        try {
            await use_automations.getState().stop(automation.uuid);
            notify(`${automation.name} stopped. Its devices are back as they were.`);
        } catch (error) {
            notify(error_message(error, `Couldn't stop ${automation.name}. Try again.`), 'negative');
        } finally {
            set_stopping(false);
        }
    };

    // Off, it doesn't run, and its timers don't go off
    const switch_on = async (is_enabled) => {
        set_switching_to(is_enabled);

        try {
            await use_automations.getState().update(automation.uuid, { is_enabled });
        } catch {
            notify(`Couldn't switch ${automation.name} ${is_enabled ? 'on' : 'off'}.`, 'negative');
        } finally {
            set_switching_to(null);
        }
    };

    return { running, run, stopping, stop, enabled: switching_to ?? automation.is_enabled, switch_on };
}
