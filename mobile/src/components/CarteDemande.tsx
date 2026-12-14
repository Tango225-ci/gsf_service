import { router } from 'expo-router';
import { StyleSheet, Text } from 'react-native';
import { couleurDemande, libelleDemande, propositionsOuvertes, resumeDemande, tonDemande, type Demande } from '@/lib/demandes';
import { couleurs } from '@/lib/theme';
import { Badge, Carte, Ligne, Petit } from './ui';

/** Carte d'une demande du client (accueil et « Mes demandes »). Avec des propositions à choisir, elle ouvre l'écran des propositions. */
export function CarteDemande({ demande: d, numero = true }: { demande: Demande; numero?: boolean }) {
  const aChoisir = d.statut === 'proposals_sent' ? propositionsOuvertes(d).length : 0;
  return (
    <Carte onPress={() => router.push(aChoisir > 0 ? `/client/propositions/${d.id}` : `/client/demande/${d.id}`)} bande={couleurDemande(d)}>
      <Ligne>
        <Text style={s.titre}>{d.titre}</Text>
        <Badge texte={libelleDemande(d)} ton={tonDemande(d)} />
      </Ligne>
      <Petit>{resumeDemande(d)}</Petit>
      {aChoisir > 0 && <Petit style={s.choix}>{aChoisir} proposition{aChoisir > 1 ? 's' : ''} à comparer</Petit>}
      {numero && <Petit style={s.numero}>{d.numero}</Petit>}
    </Carte>
  );
}

const s = StyleSheet.create({
  titre: { fontSize: 16, fontWeight: '600', color: couleurs.texte, flex: 1 },
  numero: { fontFamily: 'monospace', fontSize: 12 },
  choix: { color: couleurs.marque, fontWeight: '600' },
});
