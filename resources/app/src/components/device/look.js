// Shared bits of the device screen's look
import { MaterialIcons } from '@expo/vector-icons';

// An icon for react-native-paper's icon props, drawn from MaterialIcons as
// the rest of the app's icons are, e.g. <IconButton icon={material_icon('close')} />
export const material_icon =
    (name) =>
    ({ size, color }) => <MaterialIcons name={name} size={size} color={color} />;

// A card on the screen, like a mode's or the room list: a step off the
// screen's colour, a little further in the dark
export const card_color = (theme) => (theme.dark ? theme.colors.surfaceContainerHigh : theme.colors.surfaceContainerLow);

// A button on such a card
export const on_card_color = (theme) => (theme.dark ? theme.colors.surfaceContainerHighest : theme.colors.surface);
