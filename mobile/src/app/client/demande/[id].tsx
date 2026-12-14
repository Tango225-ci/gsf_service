import { router, useLocalSearchParams } from 'expo-router';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { FilSuivi } from '@/components/FilSuivi';
import { Avatar, Badge, Bouton, Carte, Ecran, LigneMontant, Note, Petit, TitreSection } from '@/components/ui';
import { dateCourte, dateHeure, libelleDemande, propositionsOuvertes, tonDemande, useLecture, type Demande } from '@/lib/demandes';
import type { Etape } from '@/lib/demo';
import { fcfa } from '@/lib/format';
import { couleurs } from '@/lib/theme';

/** Maquette client 6 : suivi d'une demande, avec son agent, ses services et chaque étape datée. */
export default function SuiviDemande() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { donnees: d, erreur } = useLecture<Demande>(`/demandes/${id}`);

  if (!d) {
    return (
      <Ecran titre="Demande" retour>
        {erreur ? <Note texte={erreur} ton="retard" /> : <ActivityIndicator color={couleurs.marque} />}
      </Ecran>
    );
  }

  // Étapes passées (suivi visible du client), puis la prochaine attendue
  const etapes: Etape[] = (d.suivi ?? []).map((e) => ({ titre: e.commentaire ?? 'Mise à jour', date: dateHeure(e.date), etat: 'fait' }));
  if (d.statut === 'submitted') etapes.push({ titre: 'Affectation à un agent GSF', etat: 'encours' });
  const m = d.montants;
  const aChoisir = d.statut === 'proposals_sent' ? propositionsOuvertes(d).length : 0;
  const acceptee = (service: Demande['services'][number]) => service.propositions.find((p) => p.id === service.propositionAcceptee);

  return (
    <Ecran titre={d.titre} sousTitre={d.numero} retour>
      {d.agent ? (
        <Carte>
          <View style={s.agent}>
            <Avatar nom={d.agent.nom} />
            <View style={{ flex: 1 }}>
              <Text style={s.nom}>{d.agent.nom}</Text>
              <Petit>Votre agent GSF</Petit>
            </View>
            <Bouton titre="Message" petit variante="secondaire" icone="chatbubble-outline" onPress={() => router.push(`/client/conversation/${d.id}`)} />
          </View>
        </Carte>
      ) : (
        <Note ton="marque" texte="Le coordinateur GSF affecte votre demande à un agent. Vous serez prévenu dès qu'il la prend en charge." />
      )}

      <View style={s.statut}>
        <Badge texte={libelleDemande(d)} ton={tonDemande(d)} />
        {d.envoyeeLe && <Petit>Envoyée le {dateHeure(d.envoyeeLe)}</Petit>}
      </View>

      {aChoisir > 0 && (
        <Carte style={s.aChoisir}>
          <Text style={s.nom}>
            {aChoisir} proposition{aChoisir > 1 ? 's' : ''} de votre agent
          </Text>
          <Petit>Comparez-les et choisissez celle qui vous convient pour chaque prestation.</Petit>
          <Bouton titre="Voir les propositions" icone="arrow-forward" onPress={() => router.push(`/client/propositions/${d.id}`)} />
        </Carte>
      )}
      {d.statut === 'proposal_accepted' && (
        <Note ton="ok" texte={`Proposition acceptée. À régler à la commande : ${fcfa(m.acompte, ' FCFA')}. Le paiement en ligne arrive bientôt dans l'app ; votre agent vous indique comment régler en attendant.`} />
      )}

      <TitreSection titre={d.services.length > 1 ? 'Services' : 'Votre demande'} />
      {d.services.map((service) => (
        <Carte key={service.id}>
          <Text style={s.nom}>{service.nom}</Text>
          {service.formule && <Petit>Formule : {service.formule}</Petit>}
          {service.debut && <Petit>{service.fin ? `Du ${dateCourte(service.debut)} au ${dateCourte(service.fin)}` : `Le ${dateCourte(service.debut)}`}</Petit>}
          {service.terrain && <Petit>Terrain : {service.terrain.libelle}</Petit>}
          {service.reponses
            .filter((r) => !['Dates', 'Terrain'].includes(r.libelle))
            .map((r) => (
              <Petit key={r.libelle}>
                {r.libelle} : {r.valeur}
              </Petit>
            ))}
          {service.options.length > 0 && <Petit>Options : {service.options.join(', ')}</Petit>}
          {service.surDevis && <Badge texte="Prix sur proposition" ton="accent" />}
          {acceptee(service) && (
            <Petit style={s.acceptee}>
              Choisi : {acceptee(service)!.bien?.nom ?? acceptee(service)!.libelle} · {fcfa(acceptee(service)!.total)}
            </Petit>
          )}
        </Carte>
      ))}

      {m.total > 0 && (
        <Carte>
          <LigneMontant libelle="Prestations" montant={fcfa(m.sousTotal)} />
          <LigneMontant libelle="Frais de service GSF" montant={fcfa(m.fraisGsf)} />
          <LigneMontant libelle={m.complet ? 'Total' : 'Total connu à ce jour'} montant={fcfa(m.total)} total fort />
          {m.solde > 0 && (
            <>
              <LigneMontant libelle="Acompte" montant={fcfa(m.acompte)} discret />
              <LigneMontant libelle="Solde" montant={fcfa(m.solde)} discret />
            </>
          )}
        </Carte>
      )}

      <TitreSection titre="Suivi" />
      <Carte>
        <FilSuivi etapes={etapes} />
      </Carte>
    </Ecran>
  );
}

const s = StyleSheet.create({
  agent: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  nom: { fontSize: 16, fontWeight: '600', color: couleurs.texte },
  statut: { gap: 6 },
  aChoisir: { borderColor: couleurs.marque, borderWidth: 2, gap: 8 },
  acceptee: { color: couleurs.ok, fontWeight: '600' },
});
