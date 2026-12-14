import { router } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, StyleSheet, Text } from 'react-native';
import { Cloche } from '@/components/Cloche';
import { Badge, Carte, Ecran, Ligne, Note, Petit, Puce, Puces } from '@/components/ui';
import { useLecture } from '@/lib/demandes';
import { ORDRE_URGENCES, resumeEquipe, urgence, URGENCES, type DemandeEquipe, type Urgence } from '@/lib/equipe';
import { useSession } from '@/lib/session';
import { couleurs } from '@/lib/theme';

/** Maquette agent 1 : les demandes qui me sont affectées, triées par urgence. */
export default function TachesAgent() {
  const { utilisateur } = useSession();
  const { donnees, erreur } = useLecture<DemandeEquipe[]>('/equipe/demandes');
  const [filtre, setFiltre] = useState<'tout' | Urgence>('tout');

  const taches = (donnees ?? [])
    .map((d) => ({ d, ...urgence(d) }))
    // Tri stable : le serveur envoie déjà l'échéance la plus proche en premier
    .sort((a, b) => ORDRE_URGENCES.indexOf(a.urgence) - ORDRE_URGENCES.indexOf(b.urgence));
  const nb = (u: Urgence) => taches.filter((t) => t.urgence === u).length;
  const liste = taches.filter((t) => filtre === 'tout' || t.urgence === filtre);

  return (
    <Ecran
      titre="Mes tâches"
      actionDroite={<Cloche base="/agent" />}
      sousTitre={`Bonjour ${utilisateur?.prenom ?? ''}${donnees ? ` · ${taches.length} demande${taches.length > 1 ? 's' : ''} affectée${taches.length > 1 ? 's' : ''}` : ''}`}
    >
      <Puces>
        <Puce libelle={`Tout · ${taches.length}`} actif={filtre === 'tout'} onPress={() => setFiltre('tout')} />
        {ORDRE_URGENCES.filter((u) => nb(u) > 0).map((u) => (
          <Puce key={u} libelle={`${URGENCES[u].libelle} · ${nb(u)}`} actif={filtre === u} onPress={() => setFiltre(u)} />
        ))}
      </Puces>

      {erreur && <Note texte={erreur} ton="retard" />}
      {!donnees && !erreur && <ActivityIndicator color={couleurs.marque} />}
      {donnees && liste.length === 0 && (
        <Petit>{taches.length === 0 ? 'Aucune demande ne vous est affectée pour le moment. Le coordinateur vous préviendra.' : 'Aucune demande dans ce filtre.'}</Petit>
      )}

      {liste.map(({ d, urgence: u, badge }) => (
        <Carte key={d.id} bande={URGENCES[u].couleur} onPress={() => router.push(`/agent/tache/${d.id}`)}>
          <Ligne>
            <Text style={s.titre}>{d.titre}</Text>
            <Badge texte={badge} ton={URGENCES[u].ton} />
          </Ligne>
          <Petit>{resumeEquipe(d)}</Petit>
          <Petit style={s.numero}>{d.numero}</Petit>
        </Carte>
      ))}
    </Ecran>
  );
}

const s = StyleSheet.create({
  titre: { fontSize: 16, fontWeight: '600', color: couleurs.texte, flex: 1 },
  numero: { fontFamily: 'monospace', fontSize: 12 },
});
