// A scene is at work while one of its Sleeps or Loops is: waiting, or
// repeating. Stopped then, those stop, and the states it changed go back to
// what they were before it was set.
import { ref } from 'vue';
import { useQuasar } from 'quasar';
import { useStore } from 'vuex';

export const is_at_work = (scene) => Object.keys(scene.timers ?? {}).length > 0;

// { stopping: the uuid of the scene being stopped, for its button's spinner, stop(scene) }
export function use_stop_scene() {
    const $q = useQuasar();
    const store = useStore();

    const stopping = ref(null);

    const stop = async (scene) => {
        stopping.value = scene.uuid;

        try {
            await store.dispatch('automations/stop', scene.uuid);
            $q.notify({ icon: 'sym_r_stop_circle', message: `${scene.name} stopped. Its devices are back as they were.` });
        } catch (error) {
            $q.notify({ type: 'negative', message: error.response?.data?.message ?? `Couldn't stop ${scene.name}. Try again.` });
        } finally {
            stopping.value = null;
        }
    };

    return { stopping, stop };
}
