import { Ionicons } from '@expo/vector-icons';
import { router } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { Bouton, Ecran, Note, Petit } from './ui';
import { api, messageErreur } from '@/lib/api';
import { dateHeure, useLecture } from '@/lib/demandes';
import type { ListeNotifications, NotificationApp } from '@/lib/notifications';
import { couleurs, rayons } from '@/lib/theme';

export type Espace = '/client' | '/agent' | '/coordinateur';

/** Écran de la demande, selon le rôle. */
const FICHE: Record<Espace, string> = { '/client': '/demande/', '/agent': '/tache/', '/coordinateur': '/affecter/' };

/**
 * Notifications dans l'app : chaque changement d'une demande (prise en charge, proposition reçue…).
 * Toucher une notification la marque lue et ouvre la demande (ou sa conversation).
 * `base` : préfixe des routes du rôle (/client, /agent, /coordinateur).
 */
export function EcranNotifications({ base }: { base: Espace }) {
  const { donnees: liste, erreur, remplacer } = useLecture<ListeNotifications>('/notifications');
  const [echec, setEchec] = useState<string | null>(null);

  const marquer = (ids: string[] | 'toutes', nonLues: number) =>
    liste && remplacer({ nonLues, notifications: liste.notifications.map((n) => (ids === 'toutes' || ids.includes(n.id) ? { ...n, lue: true } : n)) });

  const ouvrir = async (n: NotificationApp) => {
    if (!n.lue) {
      try {
        const r = await api.post<{ nonLues: number }>(`/notifications/${n.id}/lue`);
        marquer([n.id], r.nonLues);
      } catch (e) {
        setEchec(messageErreur(e));
      }
    }
    if (n.demande) router.push((n.type === 'message' ? `${base}/conversation/${n.demande.id}` : `${base}${FICHE[base]}${n.demande.id}`) as never);
  };

  const toutLire = async () => {
    try {
      await api.post('/notifications/lues');
      marquer('toutes', 0);
    } catch (e) {
      setEchec(messageErreur(e));
    }
  };

  return (
    <Ecran
      titre="Notifications"
      retour
      actionDroite={liste && liste.nonLues > 0 ? <Bouton titre="Tout lire" petit variante="discret" onPress={() => void toutLire()} /> : undefined}
    >
      {erreur && <Note texte={erreur} ton="retard" />}
      {echec && <Note texte={echec} ton="retard" />}
      {!liste && !erreur && <ActivityIndicator color={couleurs.marque} />}
      {liste && liste.notifications.length === 0 && <Petit>Aucune notification pour l'instant. Vous serez prévenu ici à chaque étape des demandes.</Petit>}
      {liste?.notifications.map((n) => (
        <Pressable key={n.id} accessibilityRole="button" onPress={() => void ouvrir(n)} style={[s.ligne, !n.lue && s.nonLue]}>
          <View style={[s.point, { backgroundColor: n.lue ? 'transparent' : couleurs.marque }]} />
          <View style={{ flex: 1, gap: 2 }}>
            <Text style={[s.texte, !n.lue && s.texteNonLu]}>{n.texte}</Text>
            {n.demande && (
              <Petit>
                {n.demande.titre ? `${n.demande.titre} · ` : ''}
                {n.demande.numero}
              </Petit>
            )}
            {n.le && <Petit>{dateHeure(n.le)}</Petit>}
          </View>
          {n.demande && <Ionicons name="chevron-forward" size={18} color={couleurs.discret} />}
        </Pressable>
      ))}
    </Ecran>
  );
}

const s = StyleSheet.create({
  ligne: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    padding: 12,
    borderRadius: rayons.moyen,
    backgroundColor: couleurs.carte,
    borderWidth: 1,
    borderColor: couleurs.bordure,
  },
  nonLue: { borderColor: couleurs.marque, backgroundColor: couleurs.marqueClair },
  point: { width: 8, height: 8, borderRadius: 4 },
  texte: { fontSize: 15, color: couleurs.texte },
  texteNonLu: { fontWeight: '600' },
});
