// A MaterialIcons icon whose colour fades to each new one (lib/fade.js), e.g.
// a tile's bulb lighting up as the light is switched on
import { MaterialIcons } from '@expo/vector-icons';
import { use_fading_color } from '@/lib/fade';

export default function FadingIcon({ color, ...props }) {
    return <MaterialIcons {...props} color={use_fading_color(color)} />;
}
