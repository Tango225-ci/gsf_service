import { router, useLocalSearchParams } from 'expo-router';
import { ActivityIndicator, Alert, StyleSheet, View } from 'react-native';
import { CarteClient, ServicesDemande, SuiviEquipe } from '@/components/DetailDemande';
import { CartePropositionEquipe } from '@/components/PropositionEquipe';
import { Badge, Bouton, Carte, Ecran, LigneMontant, Note, Petit, TitreSection } from '@/components/ui';
import { api, messageErreur } from '@/lib/api';
import { dateHeure, useLecture } from '@/lib/demandes';
import { urgence, URGENCES, type DemandeEquipe } from '@/lib/equipe';
import { fcfa } from '@/lib/format';
import { couleurs } from '@/lib/theme';

/**
 * Fiche d'une demande affectée à l'agent : client et contacts, note du coordinateur,
 * ce que le client a demandé, propositions et devis par prestation, montants connus et tout le suivi.
 */
export default function FicheTache() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { donnees: d, erreur, remplacer } = useLecture<DemandeEquipe>(`/equipe/demandes/${id}`);

  if (!d) {
    return (
      <Ecran titre="Demande" retour>
        {erreur ? <Note texte={erreur} ton="retard" /> : <ActivityIndicator color={couleurs.marque} />}
      </Ecran>
    );
  }

  const u = urgence(d);
  const m = d.montants;
  const aProposer = d.services.filter((s) => s.aProposer || s.propositions.length > 0);

  const retirer = async (proposition: string) => {
    try {
      remplacer(await api.delete<DemandeEquipe>(`/equipe/propositions/${proposition}`));
    } catch (e) {
      Alert.alert('Retrait impossible', messageErreur(e));
    }
  };

  return (
    <Ecran titre={d.titre} sousTitre={d.numero} retour>
      <View style={s.statut}>
        <Badge texte={u.badge} ton={URGENCES[u.urgence].ton} />
        <Petit>{d.statutLibelle}</Petit>
        {d.envoyeeLe && <Petit>· reçue le {dateHeure(d.envoyeeLe)}</Petit>}
      </View>

      <CarteClient demande={d} conversation={`/agent/conversation/${d.id}`} />
      {d.affectation?.note && <Note ton="marque" texte={`Note ${d.affectation.par ? `de ${d.affectation.par}` : 'du coordinateur'} : ${d.affectation.note}`} />}

      <TitreSection titre={d.services.length > 1 ? 'Services demandés' : 'Ce que le client demande'} />
      <ServicesDemande demande={d} />

      {aProposer.map((service) => {
        const enCours = service.propositions.filter((p) => p.statut === 'sent').length;
        return (
          <View key={service.id} style={s.bloc}>
            <TitreSection titre={`${service.devisDetaille ? 'Devis' : 'Propositions'} · ${service.nom}`} />
            {service.propositions.length === 0 && (
              <Petit>
                {service.devisDetaille
                  ? 'Le client attend votre devis : détaillez chaque prestation, puis vos frais de service.'
                  : 'Le client attend vos options : proposez un ou plusieurs biens, il choisira.'}
              </Petit>
            )}
            {service.propositions.map((p) => (
              <CartePropositionEquipe key={p.id} proposition={p} unite={service.unite} onRetirer={() => retirer(p.id)} />
            ))}
            {service.aProposer && (
              <Bouton
                titre={service.devisDetaille ? (enCours > 0 ? 'Faire un autre devis' : 'Faire le devis') : enCours > 0 ? 'Ajouter une option' : 'Faire une proposition'}
                icone="add-circle-outline"
                variante={enCours > 0 ? 'secondaire' : 'principal'}
                onPress={() => router.push(`/agent/proposition/${d.id}?service=${service.id}`)}
              />
            )}
          </View>
        );
      })}

      {m.total > 0 && (
        <>
          <TitreSection titre="Déjà chiffré à la commande" />
          <Carte>
            <LigneMontant libelle="Prestations" montant={fcfa(m.sousTotal)} />
            <LigneMontant libelle="Frais de service GSF" montant={fcfa(m.fraisGsf)} />
            <LigneMontant libelle="Total" montant={fcfa(m.total)} total fort />
          </Carte>
        </>
      )}

      <TitreSection titre="Suivi" />
      <SuiviEquipe demande={d} />
    </Ecran>
  );
}

const s = StyleSheet.create({
  statut: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 6 },
  bloc: { gap: 10 },
});
