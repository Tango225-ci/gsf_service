import { Ionicons } from '@expo/vector-icons';
import { router } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useNonLues } from '@/lib/notifications';
import type { Espace } from './Notifications';
import { couleurs } from '@/lib/theme';

/** Cloche de l'en-tête, avec le nombre de notifications non lues. Ouvre la liste des notifications. */
export function Cloche({ base = '/client' }: { base?: Espace }) {
  const nonLues = useNonLues();
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={nonLues > 0 ? `Notifications, ${nonLues} non lue${nonLues > 1 ? 's' : ''}` : 'Notifications'}
      hitSlop={10}
      onPress={() => router.push(`${base}/notifications` as never)}
      style={s.cloche}
    >
      <Ionicons name={nonLues > 0 ? 'notifications' : 'notifications-outline'} size={24} color={couleurs.texte} />
      {nonLues > 0 && (
        <View style={s.pastille}>
          <Text style={s.nombre}>{nonLues > 99 ? '99+' : nonLues}</Text>
        </View>
      )}
    </Pressable>
  );
}

const s = StyleSheet.create({
  cloche: { padding: 4 },
  pastille: {
    position: 'absolute',
    top: 0,
    right: 0,
    minWidth: 18,
    height: 18,
    borderRadius: 9,
    paddingHorizontal: 4,
    backgroundColor: couleurs.marque,
    alignItems: 'center',
    justifyContent: 'center',
  },
  nombre: { color: couleurs.surMarque, fontSize: 11, fontWeight: '700' },
});
