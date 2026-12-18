// The background of a card on the screen, as the website draws its cards: a
// lighter container in light mode, a raised one in dark mode, where the lowest
// container is darker than the screen
export const card_background = (theme) => (theme.dark ? theme.colors.surfaceContainer : theme.colors.surfaceContainerLow);
