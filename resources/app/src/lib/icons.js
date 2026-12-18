// The server names icons as the website draws them, in Material Symbols
// (e.g. "sym_r_lightbulb"). The app draws them with MaterialIcons from
// @expo/vector-icons, where the same icon is "lightbulb".
import { MaterialIcons } from '@expo/vector-icons';

// Symbols MaterialIcons has under another name, or not at all
const RENAMED = {
    humidity_percentage: 'water-drop',
};

// The MaterialIcons name of a Material Symbol, or a plain device icon for one it doesn't have
export function icon_name(symbol) {
    const name = String(symbol ?? '').replace(/^sym_[a-z]_/, '');
    const icon = RENAMED[name] ?? name.replace(/_/g, '-');

    return MaterialIcons.glyphMap[icon] ? icon : 'devices-other';
}
