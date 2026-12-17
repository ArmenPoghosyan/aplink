// Undo and redo on an automation's board. Each change to its blocks and wires
// is a step once the board has been still for a moment, so a value typed in is
// one step, and so is a drag, from where it was picked up to where it was let go.
import { computed, ref, watch } from 'vue';

// How long the board stays still before a change counts as a step
const STEP_AFTER_MS = 500;

// How many steps can be undone
const MAX_STEPS = 100;

// content: the blocks and wires as text, changing with the board
// initial: the content as the board opens, before Vue Flow has its blocks
// restore: puts a { blocks, wires } back on the board
// is_moving: whether blocks are being dragged, a step that ends when they're let go
export function use_board_history({ content, initial, restore, is_moving }) {
    // The board before each step that can be undone, and after each one undone, as text
    const past = ref([]);
    const future = ref([]);

    // The board after the last step
    const committed = ref(initial);
    let timer = null;

    // The change made since the last step becomes a step of its own
    function commit() {
        clearTimeout(timer);

        if (content.value === committed.value) {
            return;
        }

        past.value = [...past.value, committed.value].slice(-MAX_STEPS);
        future.value = [];
        committed.value = content.value;
    }

    watch(content, (now) => {
        clearTimeout(timer);

        if (now !== committed.value && !is_moving()) {
            timer = setTimeout(commit, STEP_AFTER_MS);
        }
    });

    // Takes the last board off one list, keeps the board as it is on the other, and shows it
    function step(from, to) {
        commit();

        if (!from.value.length) {
            return;
        }

        const board = from.value.at(-1);

        from.value = from.value.slice(0, -1);
        to.value = [...to.value, committed.value].slice(-MAX_STEPS);
        committed.value = board;

        restore(JSON.parse(board));
    }

    return {
        // A change not yet a step can be undone too
        can_undo: computed(() => past.value.length > 0 || content.value !== committed.value),
        can_redo: computed(() => future.value.length > 0),
        undo: () => step(past, future),
        redo: () => step(future, past),
        commit,
    };
}
