// Everything a finger presses, with a haptic as it's pressed (lib/haptics.js):
// react-native-paper's buttons, switches and rows, and React Native's
// Pressable. Screens import these from here instead of from react-native-paper
// or react-native, so every press feels the same without each screen saying so.
import { Pressable as NativePressable } from 'react-native';
import {
    Button as PaperButton,
    Checkbox as PaperCheckbox,
    IconButton as PaperIconButton,
    List as PaperList,
    Menu as PaperMenu,
    RadioButton as PaperRadioButton,
    SegmentedButtons as PaperSegmentedButtons,
    Switch as PaperSwitch,
    TouchableRipple as PaperTouchableRipple,
} from 'react-native-paper';
import { tap, tick, toggle } from '@/lib/haptics';

// `Component` with `feel` played before its `handler` prop (e.g. onPress) runs.
// Without that handler there's nothing to feel, as nothing happens. A `haptic`
// prop feels different, e.g. haptic={toggle} for a power button.
function with_feel(Component, handler, feel) {
    function Felt({ haptic = feel, ...props }) {
        const run = props[handler];

        if (!run) {
            return <Component {...props} />;
        }

        const felt = (...args) => {
            haptic();
            return run(...args);
        };

        return <Component {...props} {...{ [handler]: felt }} />;
    }

    Felt.displayName = `Felt(${Component.displayName ?? Component.name ?? 'Component'})`;

    return Felt;
}

export const Pressable = with_feel(NativePressable, 'onPress', tap);
export const Button = with_feel(PaperButton, 'onPress', tap);
export const IconButton = with_feel(PaperIconButton, 'onPress', tap);
export const TouchableRipple = with_feel(PaperTouchableRipple, 'onPress', tap);
export const Switch = with_feel(PaperSwitch, 'onValueChange', toggle);
export const SegmentedButtons = with_feel(PaperSegmentedButtons, 'onValueChange', tick);

// Each kind of checkbox and radio button, and the rows of lists and menus
export const Checkbox = Object.assign(with_feel(PaperCheckbox, 'onPress', tick), {
    Android: with_feel(PaperCheckbox.Android, 'onPress', tick),
    IOS: with_feel(PaperCheckbox.IOS, 'onPress', tick),
    Item: with_feel(PaperCheckbox.Item, 'onPress', tick),
});

// A group picks its buttons' values itself, so it's the group that's felt
export const RadioButton = Object.assign(with_feel(PaperRadioButton, 'onPress', tick), {
    Android: with_feel(PaperRadioButton.Android, 'onPress', tick),
    IOS: with_feel(PaperRadioButton.IOS, 'onPress', tick),
    Item: with_feel(PaperRadioButton.Item, 'onPress', tick),
    Group: with_feel(PaperRadioButton.Group, 'onValueChange', tick),
});

export const List = { ...PaperList, Item: with_feel(PaperList.Item, 'onPress', tap) };

export const Menu = Object.assign((props) => <PaperMenu {...props} />, {
    Item: with_feel(PaperMenu.Item, 'onPress', tap),
});
