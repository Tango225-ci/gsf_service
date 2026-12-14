import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { Avatar, Badge, Carte, Ecran, Note, Petit } from '@/components/ui';
import { useLecture } from '@/lib/demandes';
import type { AgentEquipe } from '@/lib/equipe';
import { couleurs } from '@/lib/theme';

/** L'équipe : agents et géomètres du cabinet, leur charge, leurs compétences et leurs zones. */
export default function Equipe() {
  const { donnees: agents, erreur } = useLecture<AgentEquipe[]>('/equipe/agents');

  return (
    <Ecran titre="Équipe" sousTitre={agents ? `${agents.length} agent${agents.length > 1 ? 's' : ''} actif${agents.length > 1 ? 's' : ''}` : undefined}>
      {erreur && <Note texte={erreur} ton="retard" />}
      {!agents && !erreur && <ActivityIndicator color={couleurs.marque} />}
      {agents && agents.length === 0 && <Petit>Aucun agent actif. Les comptes de l'équipe se créent dans le back-office.</Petit>}
      {agents?.map((a) => (
        <Carte key={a.id}>
          <View style={s.ligne}>
            <Avatar nom={a.nom} />
            <View style={{ flex: 1, gap: 2 }}>
              <Text style={s.nom}>{a.nom}</Text>
              <Petit>{a.poste}</Petit>
            </View>
            <Badge texte={`${a.dossiers} dossier${a.dossiers > 1 ? 's' : ''}`} ton={a.dossiers >= 7 ? 'accent' : 'marque'} />
          </View>
          <Petit>{[a.competences.map((c) => c.nom).join(', '), a.zones.join(', ')].filter(Boolean).join(' · ') || 'Ni compétence ni zone renseignée'}</Petit>
        </Carte>
      ))}
      <Petit style={{ textAlign: 'center' }}>Pour réaffecter une demande, ouvrez-la dans l'onglet « Demandes ».</Petit>
    </Ecran>
  );
}

const s = StyleSheet.create({
  ligne: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  nom: { fontSize: 15, fontWeight: '600', color: couleurs.texte },
});
