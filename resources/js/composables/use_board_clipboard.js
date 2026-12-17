// Copy and paste on automations' boards. The picked blocks, with the wires
// between them, go to a clipboard all boards in this browser share, so they
// paste into the same board or into another one. Pasted, they are new blocks
// with the same settings. On a board of another home, the devices and scenes
// that aren't in it are left out: a Device block of one is left out whole. On
// a scene's board, the blocks that go by the clock are left out.
import { block_id } from '@/composables/use_automations';

const KEY = 'aplink.board.clipboard';

// Keeps the blocks and the wires between them. Returns how many blocks were copied.
export function copy_blocks(blocks, wires) {
    const ids = new Set(blocks.map((block) => block.id));

    const clipboard = {
        blocks: blocks.map(({ id, type, position, data }) => ({ id, type, position, data })),
        wires: wires
            .filter((wire) => ids.has(wire.source) && ids.has(wire.target))
            .map(({ source, sourceHandle, target, targetHandle }) => ({ source, sourceHandle, target, targetHandle })),
    };

    localStorage.setItem(KEY, JSON.stringify(clipboard));

    return clipboard.blocks.length;
}

// The copied blocks, ready to add to a board, their top left corner at `at`:
// { blocks, wires, left_out }, or null when nothing was copied.
// devices: the board's home's devices; scenes: the uuids of the scenes it can set;
// left_out_types: the kinds of blocks the board can't have.
export function pasted_blocks({ at, devices, scenes, left_out_types = [] }) {
    const clipboard = read();

    if (!clipboard?.blocks?.length) {
        return null;
    }

    const in_home = new Map(devices.map((device) => [device.uuid, device]));
    const fit = (block) => fit_to_home(block, in_home, new Set(scenes));

    const kept = clipboard.blocks
        .filter((block) => !left_out_types.includes(block.type))
        .map(fit)
        .filter(Boolean);

    // New ids, and the same places relative to each other
    const new_ids = new Map(kept.map((block) => [block.id, block_id(block.type)]));
    const left = Math.min(...kept.map((block) => block.position.x));
    const top = Math.min(...kept.map((block) => block.position.y));

    return {
        blocks: kept.map((block) => ({
            ...block,
            id: new_ids.get(block.id),
            position: { x: at.x + block.position.x - left, y: at.y + block.position.y - top },
        })),
        wires: clipboard.wires
            .filter((wire) => new_ids.has(wire.source) && new_ids.has(wire.target))
            .map((wire) => {
                const source = new_ids.get(wire.source);
                const target = new_ids.get(wire.target);

                return { ...wire, id: `${source}.${wire.sourceHandle}-${target}`, source, target };
            }),
        left_out: clipboard.blocks.length - kept.length,
    };
}

function read() {
    try {
        return JSON.parse(localStorage.getItem(KEY));
    } catch {
        return null;
    }
}

// The block as it can be on a board of the home, or null when it can't be
function fit_to_home(block, in_home, scenes) {
    const data = JSON.parse(JSON.stringify(block.data ?? {}));

    switch (block.type) {
        case 'device':
            return in_home.has(data.device) ? { ...block, data } : null;

        case 'scene':
            return { ...block, data: { ...data, scene: scenes.has(data.scene) ? data.scene : null } };

        case 'set_state':
        case 'adjust': {
            // Saved before a Set State could take more devices, it has one device instead
            const { device, ...rest } = data;
            const picked = (data.devices ?? (device ? [device] : [])).filter((uuid) => in_home.has(uuid));

            // Only the states one of the devices left has
            const has = (field) => picked.some((uuid) => in_home.get(uuid).abilities.includes(field));
            const only_had = (values) => Object.fromEntries(Object.entries(values ?? {}).filter(([field]) => has(field)));

            return {
                ...block,
                data:
                    block.type === 'set_state'
                        ? { ...rest, devices: picked, state: only_had(data.state) }
                        : { ...rest, devices: picked, by: only_had(data.by), toggle: (data.toggle ?? []).filter(has) },
            };
        }

        default:
            return { ...block, data };
    }
}
