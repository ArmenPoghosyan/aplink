// A settings section on a rounded card: its icon, title and what it's for,
// over its content (the website's Components/SectionCard.vue)
import { StyleSheet, View } from 'react-native';
import { Text, useTheme } from 'react-native-paper';
import ToneIcon from '@/components/screens/ToneIcon';
import { card_background } from '@/components/screens/surfaces';

export default function SectionCard({ title, description, icon, tone = 'cyan', children }) {
    const theme = useTheme();

    return (
        <View style={[styles.card, { backgroundColor: card_background(theme) }]}>
            <View style={styles.header}>
                {icon ? <ToneIcon icon={icon} tone={tone} size={48} radius={16} icon_size={24} /> : null}
                <View style={styles.titles}>
                    <Text variant="titleLarge">{title}</Text>
                    {description ? (
                        <Text variant="bodyMedium" style={{ color: theme.colors.onSurfaceVariant }}>
                            {description}
                        </Text>
                    ) : null}
                </View>
            </View>

            {children}
        </View>
    );
}

const styles = StyleSheet.create({
    card: {
        gap: 20,
        padding: 20,
        borderRadius: 28,
    },
    header: {
        flexDirection: 'row',
        alignItems: 'flex-start',
        gap: 16,
    },
    titles: {
        flex: 1,
        gap: 4,
    },
});
