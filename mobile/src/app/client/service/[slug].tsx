import { Image } from 'expo-image';
import { router, useLocalSearchParams } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';
import { Badge, Bouton, Carte, Chargement, Ecran, LigneMontant, Note, Petit, Puces } from '@/components/ui';
import { prixAffiche, useCatalogue } from '@/lib/catalogue';
import { fcfa } from '@/lib/format';
import { illustration } from '@/lib/illustrations';
import { couleurs, rayons } from '@/lib/theme';

const MODES = { fixe: 'Prix fixe', unite: "Prix à l'unité", des: 'À partir de', devis: 'Sur devis' };

/** Maquette client 2 : fiche d'un service avec ses tarifs, ses options et ce qui est inclus. */
export default function FicheService() {
  const { slug } = useLocalSearchParams<{ slug: string }>();
  const { service: trouver, chargement, erreur, recharger } = useCatalogue();
  const service = trouver(slug ?? '');

  if (chargement) return <Chargement />;
  if (!service) {
    return (
      <Ecran titre="Service" retour>
        <Note texte={erreur ?? "Ce service n'existe pas ou n'est plus proposé."} ton="retard" />
        {erreur && <Bouton titre="Réessayer" variante="secondaire" petit onPress={() => void recharger()} />}
      </Ecran>
    );
  }

  const appel = service.mode === 'devis' ? 'Demander un devis' : service.mode === 'des' ? 'Faire ma demande' : `Commander · ${prixAffiche(service)}`;

  return (
    <Ecran
      titre={service.nom}
      retour
      piedDePage={<Bouton titre={appel} onPress={() => router.push(`/client/nouvelle-demande?service=${service.slug}`)} />}
    >
      {illustration(service.slug, service.categorie) && <Image source={illustration(service.slug, service.categorie)} style={s.image} contentFit="cover" />}
      <View style={s.rangee}>
        <Badge texte={MODES[service.mode]} ton={service.mode === 'devis' ? 'accent' : 'marque'} />
        <Text style={s.prix}>{prixAffiche(service)}</Text>
      </View>
      {service.description && <Text style={s.description}>{service.description}</Text>}

      {service.formules && (
        <Carte>
          <Text style={s.titre}>{service.categorie === 'foncier' ? 'Tarifs selon la zone' : 'Tarifs'}</Text>
          {service.formules.map((f) => (
            <LigneMontant key={f.id} libelle={f.capacite ? `${f.libelle} · ${f.capacite}` : f.libelle} montant={fcfa(f.prix)} fort />
          ))}
          {service.fraisGsf ? <Petit>Hors frais de service GSF, affichés à part</Petit> : null}
        </Carte>
      )}

      {service.options && (
        <Carte>
          <Text style={s.titre}>Options</Text>
          {service.options.map((o) => (
            <LigneMontant key={o.id} libelle={o.libelle} montant={o.montant === null ? 'Sur devis' : `+ ${fcfa(o.montant)}`} />
          ))}
        </Carte>
      )}

      {service.fraisOfficiels && (
        <Carte>
          <Text style={s.titre}>Frais officiels, payés à l'administration</Text>
          {service.fraisOfficiels.map((f) => (
            <LigneMontant key={f.libelle} libelle={f.libelle} montant={fcfa(f.montant)} />
          ))}
        </Carte>
      )}

      {service.inclus && (
        <Puces>
          {service.inclus.map((i) => (
            <Badge key={i} texte={i} />
          ))}
        </Puces>
      )}

      {service.procurationRequise && <Note texte="Vous signerez une procuration dans l'app : elle permet à GSF de faire la démarche en votre nom." />}
      {service.bienRequis && <Note texte="La demande se rattache à l'un de vos terrains, enregistré dans « Mes biens »." />}

      <Petit>
        {service.fraisGsf
          ? `Frais de service GSF : ${fcfa(service.fraisGsf)}, affichés à part.`
          : service.mode === 'devis'
            ? 'Votre agent vous envoie un devis détaillé, frais de service GSF compris.'
            : 'Le prix exact et les frais de service GSF figurent dans la proposition de votre agent.'}
      </Petit>
      <Petit>
        {service.acompte === null
          ? 'Payé en totalité à la commande.'
          : `Acompte de ${service.acompte} % à la commande, solde à la livraison.`}
      </Petit>
    </Ecran>
  );
}

const s = StyleSheet.create({
  image: { width: '100%', aspectRatio: 16 / 9, borderRadius: rayons.moyen },
  rangee: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  prix: { fontSize: 18, fontWeight: '700', color: couleurs.marque },
  description: { fontSize: 15, color: couleurs.texte, lineHeight: 22 },
  titre: { fontSize: 15, fontWeight: '600', color: couleurs.texte, marginBottom: 2 },
});
