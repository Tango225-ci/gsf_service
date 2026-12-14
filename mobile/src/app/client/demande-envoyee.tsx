import { Ionicons } from '@expo/vector-icons';
import { router, useLocalSearchParams } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';
import { Bouton, Ecran, Petit } from '@/components/ui';
import { fcfa } from '@/lib/format';
import { couleurs } from '@/lib/theme';

/** Confirmation après l'envoi d'une demande. */
export default function DemandeEnvoyee() {
  const { id, numero, complet, acompte } = useLocalSearchParams<{ id?: string; numero?: string; complet?: string; acompte?: string }>();
  const montant = Number(acompte ?? 0);

  return (
    <Ecran>
      <View style={s.centre}>
        <Ionicons name="checkmark-circle" size={72} color={couleurs.marque} />
        <Text style={s.titre}>Demande envoyée</Text>
        {numero && <Text style={s.numero}>{numero}</Text>}
        <Petit style={s.texte}>
          {complet === '1' && montant > 0
            ? `Le coordinateur GSF l'affecte à un agent. Votre agent confirme la demande, puis vous réglez ${fcfa(montant)}.`
            : "Le coordinateur GSF l'affecte à un agent. Vous recevrez une notification dès que votre agent vous enverra ses propositions."}
        </Petit>
      </View>
      {id ? (
        <Bouton titre="Suivre ma demande" onPress={() => router.replace(`/client/demande/${id}`)} />
      ) : (
        <Bouton titre="Voir mes demandes" onPress={() => router.replace('/client/demandes')} />
      )}
      <Bouton titre="Retour à l'accueil" variante="discret" onPress={() => router.replace('/client')} />
    </Ecran>
  );
}

const s = StyleSheet.create({
  centre: { alignItems: 'center', gap: 12, paddingVertical: 48 },
  titre: { fontSize: 24, fontWeight: '700', color: couleurs.texte },
  numero: { fontFamily: 'monospace', fontSize: 14, color: couleurs.discret },
  texte: { textAlign: 'center', fontSize: 15, lineHeight: 22 },
});
