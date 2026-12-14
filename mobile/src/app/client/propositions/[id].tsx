import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, Alert, Linking, StyleSheet, Text, View } from 'react-native';
import { RangeePhotos } from '@/components/Photos';
import { Badge, Bouton, Carte, Ecran, Ligne, LigneMontant, Note, Petit, TitreSection } from '@/components/ui';
import { api, messageErreur } from '@/lib/api';
import { dateCourte, dateHeure, partsProposition, servicesAChoisir, useLecture, type Demande, type PropositionClient } from '@/lib/demandes';
import { montantsProposition } from '@/lib/equipe';
import { fcfa } from '@/lib/format';
import { couleurs } from '@/lib/theme';

type Service = Demande['services'][number];

/**
 * Maquette client 4 : le client compare les propositions de chaque prestation, en choisit une par prestation
 * et les accepte ensemble. Les montants de la demande sont alors figés (acompte, solde).
 */
export default function Propositions() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { donnees: d, erreur } = useLecture<Demande>(`/demandes/${id}`);

  if (!d) {
    return (
      <Ecran titre="Propositions" retour>
        {erreur ? <Note texte={erreur} ton="retard" /> : <ActivityIndicator color={couleurs.marque} />}
      </Ecran>
    );
  }

  return <Choix demande={d} />;
}

function Choix({ demande: d }: { demande: Demande }) {
  const aChoisir = servicesAChoisir(d);
  const [choix, setChoix] = useState<Record<string, string>>({});
  const [envoi, setEnvoi] = useState(false);
  const [echec, setEchec] = useState<string | null>(null);

  const ouvertes = (s: Service) => s.propositions.filter((p) => p.statut === 'sent' && !p.expiree);
  const sansOption = aChoisir.filter((s) => ouvertes(s).length === 0);
  const manquants = aChoisir.filter((s) => !choix[s.id]);
  const choisies = aChoisir.map((s) => s.propositions.find((p) => p.id === choix[s.id])).filter((p): p is PropositionClient => !!p);

  // Montants de la demande une fois les choix acceptés : prix fixe déjà connu + propositions choisies
  const ajout = choisies.reduce(
    (t, p) => {
      const { prestations, fraisOfficiels } = partsProposition(p);
      const m = montantsProposition(prestations, fraisOfficiels, p.fraisGsf, p.acompte);
      return { total: t.total + m.total, commande: t.commande + m.aLaCommande, solde: t.solde + m.solde };
    },
    { total: 0, commande: 0, solde: 0 },
  );
  const total = d.montants.total + ajout.total;
  const commande = d.montants.acompte + ajout.commande;
  const solde = d.montants.solde + ajout.solde;

  const accepter = () => {
    const envoyer = async () => {
      setEnvoi(true);
      setEchec(null);
      try {
        await api.post(`/demandes/${d.id}/acceptation`, { choix: choisies.map((p) => p.id) });
        router.back();
      } catch (e) {
        setEchec(messageErreur(e));
        setEnvoi(false);
      }
    };
    Alert.alert(
      choisies.length > 1 ? 'Accepter ces propositions ?' : 'Accepter cette proposition ?',
      `${choisies.map((p) => p.libelle).join(', ')}. Total ${fcfa(total, ' FCFA')}, dont ${fcfa(commande)} à la commande. Les autres propositions seront écartées.`,
      [
        { text: 'Annuler', style: 'cancel' },
        { text: 'Accepter', onPress: () => void envoyer() },
      ],
    );
  };

  const autresOptions = () => {
    const services = aChoisir.map((s) => s.nom.toLowerCase()).join(' et ');
    const texte = `Bonjour, aucune option ne me convient pour ${services}. Pourriez-vous m'en proposer d'autres ? `;
    router.push({ pathname: '/client/conversation/[id]', params: { id: d.id, texte } });
  };

  const fixes = d.services.filter((s) => !s.surDevis);

  return (
    <Ecran
      titre="Propositions"
      sousTitre={`${d.titre} · ${d.numero}`}
      retour
      piedDePage={
        aChoisir.length > 0 && sansOption.length === 0 ? (
          <View style={{ gap: 8 }}>
            {choisies.length > 0 && (
              <View style={s.recap}>
                <LigneMontant libelle="Total de la demande" montant={fcfa(total, ' FCFA')} fort />
                <LigneMontant libelle="À la commande" montant={fcfa(commande)} discret />
                {solde > 0 && <LigneMontant libelle="Solde" montant={fcfa(solde)} discret />}
              </View>
            )}
            <Bouton
              titre={manquants.length > 0 ? `Choisissez : ${manquants.map((x) => x.nom.toLowerCase()).join(', ')}` : choisies.length > 1 ? 'Accepter ces propositions' : 'Accepter cette proposition'}
              icone={manquants.length > 0 ? undefined : 'checkmark'}
              desactive={manquants.length > 0}
              chargement={envoi}
              onPress={accepter}
            />
          </View>
        ) : undefined
      }
    >
      {aChoisir.length === 0 && <Note ton="ok" texte="Vous avez déjà fait votre choix : retrouvez-le dans le suivi de la demande." />}
      {sansOption.map((x) => (
        <Note key={x.id} ton="marque" texte={`Votre agent prépare encore des propositions pour « ${x.nom} ». Vous pourrez tout accepter ensemble dès qu'elles arrivent.`} />
      ))}

      {aChoisir.map((service) => (
        <View key={service.id} style={{ gap: 10 }}>
          <TitreSection titre={service.nom} />
          {service.debut && <Petit>{service.fin ? `Du ${dateCourte(service.debut)} au ${dateCourte(service.fin)}` : `Le ${dateCourte(service.debut)}`}</Petit>}
          {service.propositions.map((p) => (
            <CarteProposition
              key={p.id}
              proposition={p}
              choisie={choix[service.id] === p.id}
              onChoisir={() => setChoix((c) => ({ ...c, [service.id]: p.id }))}
            />
          ))}
        </View>
      ))}

      {fixes.length > 0 && aChoisir.length > 0 && (
        <Petit style={{ textAlign: 'center' }}>
          {fixes.map((x) => x.nom).join(', ')} : prix fixe, sans proposition ; déjà compris dans les montants ci-dessous.
        </Petit>
      )}
      {echec && <Note texte={echec} ton="retard" />}
      {aChoisir.length > 0 && <Bouton titre="Aucune option ne convient ? Demander d'autres propositions" variante="discret" petit onPress={autresOptions} />}
    </Ecran>
  );
}

function CarteProposition({ proposition: p, choisie, onChoisir }: { proposition: PropositionClient; choisie: boolean; onChoisir: () => void }) {
  const { prestations, fraisOfficiels } = partsProposition(p);
  const m = montantsProposition(prestations, fraisOfficiels, p.fraisGsf, p.acompte);

  return (
    <Carte style={[choisie && s.choisie, p.expiree && { opacity: 0.6 }]}>
      <RangeePhotos photos={p.photos} taille={120} />
      <Ligne>
        <Text style={s.titre}>{p.bien?.nom ?? p.libelle}</Text>
        <Badge texte={p.expiree ? 'Expirée' : p.libelle} ton={p.expiree ? 'neutre' : choisie ? 'marque' : 'neutre'} />
      </Ligne>
      {p.description && <Petit>{p.description}</Petit>}
      {(p.lieu || p.adresse) && <Petit>Lieu : {[p.lieu, p.adresse].filter(Boolean).join(' · ')}</Petit>}
      {p.carte && <Bouton titre="Voir sur la carte" petit variante="discret" icone="map-outline" onPress={() => void Linking.openURL(p.carte!)} />}

      <View style={s.montants}>
        {p.lignes.length > 0 ? (
          p.lignes.map((l, i) => <LigneMontant key={i} libelle={`${l.libelle}${l.type === 'frais_officiels' ? ' (frais officiels)' : ''}`} montant={fcfa(l.montant)} />)
        ) : (
          <LigneMontant libelle={`${fcfa(p.prixUnitaire)} × ${p.quantite}`} montant={fcfa(p.total)} />
        )}
        <LigneMontant libelle="Frais de service GSF" montant={fcfa(p.fraisGsf)} />
        <LigneMontant libelle="Total" montant={fcfa(m.total, ' FCFA')} total fort />
        <LigneMontant libelle={`À la commande (acompte ${p.acompte} % + frais)`} montant={fcfa(m.aLaCommande)} discret />
        {m.solde > 0 && <LigneMontant libelle="Solde" montant={fcfa(m.solde)} discret />}
      </View>
      {p.valableJusquau && <Petit>{p.expiree ? 'Expirée le' : "Valable jusqu'au"} {dateHeure(p.valableJusquau)}</Petit>}

      {!p.expiree && (
        <Bouton titre={choisie ? 'Choisie' : 'Choisir'} icone={choisie ? 'checkmark' : undefined} petit variante={choisie ? 'principal' : 'secondaire'} onPress={onChoisir} />
      )}
    </Carte>
  );
}

const s = StyleSheet.create({
  choisie: { borderColor: couleurs.marque, borderWidth: 2 },
  titre: { fontSize: 16, fontWeight: '600', color: couleurs.texte, flex: 1 },
  montants: { gap: 4, borderTopWidth: 1, borderTopColor: couleurs.bordure, paddingTop: 8 },
  recap: { gap: 2 },
});
