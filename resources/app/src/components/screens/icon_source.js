// Paper draws its own icons from MaterialCommunityIcons, but the app's icons
// are MaterialIcons, as the server names them (lib/icons.js). Paper's buttons,
// list items and menu items take them this way:
//
//   <IconButton icon={material('play-arrow')} />
import { MaterialIcons } from '@expo/vector-icons';

export const material =
    (name) =>
    ({ size, color }) => <MaterialIcons name={name} size={size} color={color} />;
