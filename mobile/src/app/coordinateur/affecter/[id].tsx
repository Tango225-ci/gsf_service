import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { CarteClient, ServicesDemande, SuiviEquipe } from '@/components/DetailDemande';
import { Avatar, Badge, Bouton, Carte, Champ, Ecran, Ligne, Note, Petit, TitreSection } from '@/components/ui';
import { api, messageErreur } from '@/lib/api';
import { dateHeure, useLecture } from '@/lib/demandes';
import { urgence, URGENCES, type AgentEquipe, type DemandeEquipe } from '@/lib/equipe';
import { couleurs } from '@/lib/theme';

/**
 * Maquette coordinateur 2 : la demande reçue, puis le choix de l'agent.
 * Suggestions selon les compétences, les moins chargés d'abord. Un seul agent par demande.
 */
export default function AffecterDemande() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { donnees: d, erreur } = useLecture<DemandeEquipe>(`/equipe/demandes/${id}`);
  const { donnees: agents } = useLecture<AgentEquipe[]>(`/equipe/agents?demande=${id}`);
  const [choix, setChoix] = useState<string | null>(null);
  const [voirTout, setVoirTout] = useState(false);
  const [note, setNote] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const [message, setMessage] = useState<string | null>(null);

  if (!d) {
    return (
      <Ecran titre="Demande" retour>
        {erreur ? <Note texte={erreur} ton="retard" /> : <ActivityIndicator color={couleurs.marque} />}
      </Ecran>
    );
  }

  const candidats = (agents ?? []).filter((a) => a.id !== d.agent?.id);
  const suggeres = candidats.filter((a) => a.suggere);
  const autres = candidats.filter((a) => !a.suggere);
  // Sans agent compétent, toute l'équipe est proposée d'emblée
  const montrerAutres = voirTout || suggeres.length === 0;
  const choisi = candidats.find((a) => a.id === (choix ?? suggeres[0]?.id));
  const u = urgence(d);

  const affecter = async () => {
    if (!choisi) return;
    setEnvoi(true);
    setMessage(null);
    try {
      await api.post(`/equipe/demandes/${d.id}/affectation`, { agent: choisi.id, note: note.trim() || null });
      router.back();
    } catch (e) {
      setMessage(messageErreur(e));
      setEnvoi(false);
    }
  };

  return (
    <Ecran
      titre={d.agent ? 'Réaffecter la demande' : 'Affecter la demande'}
      sousTitre={d.numero}
      retour
      piedDePage={
        <Bouton
          titre={choisi ? `${d.agent ? 'Réaffecter' : 'Affecter'} à ${choisi.nom}` : 'Choisissez un agent'}
          desactive={!choisi}
          chargement={envoi}
          onPress={() => void affecter()}
        />
      }
    >
      <Carte>
        <Ligne>
          <Text style={s.titre}>{d.titre}</Text>
          {d.agent ? <Badge texte="Affectée" ton="ok" /> : <Badge texte={u.badge} ton={URGENCES[u.urgence].ton} />}
        </Ligne>
        {d.envoyeeLe && <Petit>Reçue le {dateHeure(d.envoyeeLe)}</Petit>}
      </Carte>
      <CarteClient demande={d} conversation={`/coordinateur/conversation/${d.id}`} />

      <TitreSection titre={d.services.length > 1 ? 'Services demandés' : 'Demande'} />
      <ServicesDemande demande={d} />

      {d.agent && (
        <>
          <TitreSection titre="Agent actuel" />
          <Carte>
            <View style={s.agent}>
              <Avatar nom={d.agent.nom} />
              <View style={{ flex: 1 }}>
                <Text style={s.nom}>{d.agent.nom}</Text>
                {d.affectation && <Petit>Affecté le {dateHeure(d.affectation.le)}</Petit>}
              </View>
            </View>
            {d.affectation?.note && <Petit>Note : {d.affectation.note}</Petit>}
          </Carte>
        </>
      )}

      {!agents && <ActivityIndicator color={couleurs.marque} />}
      {suggeres.length > 0 && <TitreSection titre={d.agent ? 'Réaffecter à · agents suggérés' : 'Agents suggérés'} />}
      {suggeres.map((a) => (
        <CarteAgent key={a.id} agent={a} choisi={choisi?.id === a.id} onPress={() => setChoix(a.id)} />
      ))}
      {agents && candidats.length === 0 && <Petit>Aucun autre agent actif dans l'équipe.</Petit>}
      {montrerAutres ? (
        <>
          {autres.length > 0 && <TitreSection titre={suggeres.length > 0 ? 'Autres agents' : "Toute l'équipe"} />}
          {autres.map((a) => (
            <CarteAgent key={a.id} agent={a} choisi={choisi?.id === a.id} onPress={() => setChoix(a.id)} />
          ))}
        </>
      ) : (
        autres.length > 0 && <Bouton titre="Voir toute l'équipe" variante="discret" petit onPress={() => setVoirTout(true)} />
      )}

      <Champ libelle="Note pour l'agent (facultatif)" multiline value={note} onChangeText={setNote} placeholder="Ex. client joignable le soir sur WhatsApp" />
      {message && <Note texte={message} ton="retard" />}

      <TitreSection titre="Suivi" />
      <SuiviEquipe demande={d} />
    </Ecran>
  );
}

function CarteAgent({ agent: a, choisi, onPress }: { agent: AgentEquipe; choisi: boolean; onPress: () => void }) {
  return (
    <Carte onPress={onPress} style={choisi && { borderColor: couleurs.marque, borderWidth: 2 }}>
      <View style={s.agent}>
        <Avatar nom={a.nom} />
        <View style={{ flex: 1 }}>
          <Text style={s.nom}>{a.nom}</Text>
          <Petit>{a.poste}</Petit>
        </View>
        {choisi && <Badge texte="Choisi" />}
      </View>
      <Petit>
        {a.dossiers} dossier{a.dossiers > 1 ? 's' : ''} en cours{a.zones.length > 0 ? ` · ${a.zones.join(', ')}` : ''}
      </Petit>
      {a.competences.length > 0 && <Petit>{a.competences.map((c) => c.nom).join(', ')}</Petit>}
    </Carte>
  );
}

const s = StyleSheet.create({
  titre: { fontSize: 16, fontWeight: '600', color: couleurs.texte, flex: 1 },
  agent: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  nom: { fontSize: 15, fontWeight: '600', color: couleurs.texte },
});
