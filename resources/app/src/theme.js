// The app's look: Material 3 around the brand cyan on neutral surfaces, the
// same colours as the website (resources/css/app.scss). Screens read them with
// useTheme() from react-native-paper: theme.colors.* for the colour roles, and
// tone(theme, 'amber') for a colour family.
import { MD3DarkTheme, MD3LightTheme } from 'react-native-paper';

// Each colour family, e.g. lights are amber: a soft container colour for "on"
// tiles and a solid colour for icons, fills and switches. Light, then dark.
const TONES = {
    amber: [['#ffe7a3', '#3a2a00', '#f2a900', '#2b1f00'], ['#4a4024', '#f8de8e', '#f2c14e', '#2b1f00']],
    green: [['#c4f1d9', '#00391f', '#22a06b', '#ffffff'], ['#0c4f31', '#a6f2c8', '#5fd69c', '#003920']],
    violet: [['#e9ddff', '#2a0e66', '#7c5cfa', '#ffffff'], ['#432d96', '#e9ddff', '#b9a3ff', '#2a0e66']],
    cyan: [['#c6f1fa', '#00363f', '#0e9fb8', '#ffffff'], ['#004e5c', '#b9eef8', '#4fd3ea', '#00363f']],
    rose: [['#ffd9e2', '#4a0a23', '#e5487a', '#ffffff'], ['#6b1a38', '#ffd9e2', '#ff8fb0', '#4a0a23']],
    blue: [['#d8e2ff', '#00205a', '#3d6df2', '#ffffff'], ['#233f8f', '#d8e2ff', '#9db6ff', '#00205a']],
    orange: [['#ffdcc6', '#3e1a00', '#f2711c', '#ffffff'], ['#6a3000', '#ffdcc6', '#ffa36b', '#3e1a00']],
    slate: [['#dde3f5', '#141b2c', '#5b6b9a', '#ffffff'], ['#3c4257', '#dde3f7', '#aab8e8', '#141b2c']],
};

// { container, on_container, solid, on_solid } of a colour family, cyan for one it doesn't know
export function tone(theme, name) {
    const [container, on_container, solid, on_solid] = (TONES[name] ?? TONES.cyan)[theme.dark ? 1 : 0];

    return { container, on_container, solid, on_solid };
}

export const light_theme = {
    ...MD3LightTheme,
    roundness: 4,
    colors: {
        ...MD3LightTheme.colors,
        primary: '#00819a',
        onPrimary: '#ffffff',
        primaryContainer: '#b8eefa',
        onPrimaryContainer: '#001f26',
        secondaryContainer: '#cfe6ec',
        onSecondaryContainer: '#0a1f24',
        tertiary: '#6d4fd8',
        tertiaryContainer: '#e8deff',
        onTertiaryContainer: '#22005d',
        // The screen is the website's content card, with tiles on it
        background: '#ffffff',
        surface: '#ffffff',
        onSurface: '#1f1f1f',
        surfaceVariant: '#e9eef6',
        onSurfaceVariant: '#444746',
        outline: '#747775',
        outlineVariant: '#c4c7c5',
        inverseSurface: '#303030',
        inverseOnSurface: '#f2f2f2',
        elevation: {
            ...MD3LightTheme.colors.elevation,
            level1: '#f8fafd',
            level2: '#f0f4f9',
            level3: '#e9eef6',
        },
        // Not Paper's: the surface containers, and the device tiles that sit on the screen.
        // Bars and sheets are surfaceContainer, as the website's frame.
        surfaceContainerLow: '#f8fafd',
        surfaceContainer: '#f0f4f9',
        surfaceContainerHigh: '#e9eef6',
        surfaceContainerHighest: '#dde3ea',
        tile: '#f0f4f9',
    },
};

export const dark_theme = {
    ...MD3DarkTheme,
    roundness: 4,
    colors: {
        ...MD3DarkTheme.colors,
        primary: '#5cd6ee',
        onPrimary: '#00363f',
        primaryContainer: '#004e5b',
        onPrimaryContainer: '#b8eefa',
        secondaryContainer: '#0f4855',
        onSecondaryContainer: '#c4eef7',
        tertiary: '#cdbdff',
        tertiaryContainer: '#4f3a9e',
        onTertiaryContainer: '#e8deff',
        background: '#1f1f1f',
        surface: '#1f1f1f',
        onSurface: '#e3e3e3',
        surfaceVariant: '#2f3033',
        onSurfaceVariant: '#c4c7c5',
        outline: '#8e918f',
        outlineVariant: '#444746',
        inverseSurface: '#e3e3e3',
        inverseOnSurface: '#303030',
        elevation: {
            ...MD3DarkTheme.colors.elevation,
            level1: '#1b1b1b',
            level2: '#28292a',
            level3: '#2f3033',
        },
        surfaceContainerLow: '#1b1b1b',
        surfaceContainer: '#28292a',
        surfaceContainerHigh: '#2f3033',
        surfaceContainerHighest: '#393a3d',
        tile: '#2f3033',
    },
};
