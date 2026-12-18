// The message of the moment at the bottom of the screen (store/notices.js)
import { Snackbar, useTheme } from 'react-native-paper';
import { use_notices } from '@/store/notices';

export default function Notices() {
    const theme = useTheme();
    const notice = use_notices((state) => state.notice);
    const hide = use_notices((state) => state.hide);

    const background = notice?.type === 'negative' ? theme.colors.errorContainer : theme.colors.inverseSurface;
    const color = notice?.type === 'negative' ? theme.colors.onErrorContainer : theme.colors.inverseOnSurface;

    return (
        <Snackbar
            key={notice?.key}
            visible={Boolean(notice)}
            onDismiss={hide}
            duration={4000}
            style={{ backgroundColor: background, marginBottom: 72 }}
            theme={{ colors: { inverseOnSurface: color } }}
        >
            {notice?.message ?? ''}
        </Snackbar>
    );
}
