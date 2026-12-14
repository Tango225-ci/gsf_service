import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { ChampDate } from '@/components/Calendrier';
import { ChampPhotos, type Photo } from '@/components/Photos';
import { ChampLieu, ChampSelection } from '@/components/Selection';
import { Bouton, Carte, Champ, Ecran, Groupe, Ligne as LigneVue, LigneMontant, Note, Petit, Puce, Puces } from '@/components/ui';
import { api, ErreurApi, messageErreur } from '@/lib/api';
import { useCatalogue } from '@/lib/catalogue';
import { dateCourte, useLecture } from '@/lib/demandes';
import { montantsProposition, type ChoixClient, type DemandeEquipe, type Partenaires, type ServiceEquipe, type TypeLigne } from '@/lib/equipe';
import { fcfa } from '@/lib/format';
import { couleurs } from '@/lib/theme';

interface LigneDevis {
  libelle: string;
  type: TypeLigne;
  montant: string;
}

interface Option {
  /** Bien du partenaire, ou null pour un autre bien décrit par l'agent. */
  bien: string | null;
  description: string;
  prix: string;
  quantite: string;
  cout: string;
  frais: string;
  /** Véhicule hors partenaire. */
  marque: string | null;
  serie: string;
  /** Résidence hors partenaire : commune, quartier ou repère ; lien de carte pour toute résidence. */
  lieu: string | null;
  adresse: string;
  carte: string;
  photos: Photo[];
}

interface Bien {
  id: string;
  libelle: string;
  prixClient: number;
  prixPartenaire: number;
  ecarts: string[];
  /** Résidence : lieu et adresse de la fiche du partenaire. */
  lieu?: string | null;
  adresse?: string | null;
}

const TYPES_LIGNE: { type: TypeLigne; libelle: string }[] = [
  { type: 'service', libelle: 'Prestation' },
  { type: 'option', libelle: 'Option' },
  { type: 'frais_officiels', libelle: 'Frais officiels' },
];

/** Nombre d'options envoyées en une fois (comme le serveur). */
const MAX_OPTIONS = 5;
const AUTRE = 'autre';

/** Date ISO dans n jours (« 2026-12-17 »). */
function dansJours(n: number): string {
  const d = new Date();
  d.setDate(d.getDate() + n);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

const entier = (v: string) => Number(v.replace(/\D/g, '') || 0);
const chiffres = (v: string) => v.replace(/\D/g, '');

/**
 * Maquette agent 2 : les propositions pour une prestation de la demande.
 * Résidence, véhicule : une à cinq options au choix, chacune avec son bien, son tarif et ses frais GSF ;
 * jamais sous le budget du client, et seuls les biens conformes à ses choix sont proposés.
 * Sur devis : un devis ligne par ligne. Frais GSF en montant fixe, jamais en pourcentage.
 */
export default function NouvelleProposition() {
  const { id, service: serviceId } = useLocalSearchParams<{ id: string; service: string }>();
  const { donnees: d, erreur } = useLecture<DemandeEquipe>(`/equipe/demandes/${id}`);
  const service = d?.services.find((s) => s.id === serviceId);

  if (!d || !service) {
    return (
      <Ecran titre="Nouvelle proposition" retour>
        {erreur ? <Note texte={erreur} ton="retard" /> : d ? <Note texte="Cette prestation n'existe plus dans la demande." ton="retard" /> : <ActivityIndicator color={couleurs.marque} />}
      </Ecran>
    );
  }

  return <Formulaire demande={d} service={service} />;
}

function Formulaire({ demande: d, service }: { demande: DemandeEquipe; service: ServiceEquipe }) {
  const devis = service.devisDetaille;
  const choix = service.choixClient;
  const typeBien = service.unite === 'nuit' ? 'residences' : service.unite === 'jour' ? 'vehicules' : null;
  const { donnees: partenaires } = useLecture<Partenaires>(typeBien ? `/equipe/partenaires?service=${service.id}` : null);

  // Prix d'un véhicule avec chauffeur : location + chauffeur
  const biens: Bien[] = !typeBien || !partenaires
    ? []
    : typeBien === 'residences'
      ? partenaires.residences.map((b) => ({ id: b.id, libelle: `${b.nom} · ${b.partenaire}`, prixClient: b.prixClient, prixPartenaire: b.prixPartenaire, ecarts: b.ecarts, lieu: b.lieu, adresse: b.adresse }))
      : partenaires.vehicules.map((v) => ({
          id: v.id,
          libelle: `${v.nom}${v.categorie ? ` (${v.categorie})` : ''} · ${v.partenaire}`,
          prixClient: v.prixClient + (choix?.chauffeur ? (v.prixChauffeur ?? 0) : 0),
          prixPartenaire: v.prixPartenaire,
          ecarts: v.ecarts,
        }));
  const { catalogue } = useCatalogue();
  const bien = (o: Option) => biens.find((b) => b.id === o.bien);
  const conformes = biens.filter((b) => b.ecarts.length === 0);
  const ecartes = biens.filter((b) => b.ecarts.length > 0);

  const nouvelleOption = (): Option => ({
    bien: null,
    description: '',
    prix: '',
    quantite: String(service.quantite || 1),
    cout: '',
    frais: '',
    marque: null,
    serie: '',
    lieu: null,
    adresse: '',
    carte: '',
    photos: [],
  });
  const [options, setOptions] = useState<Option[]>([nouvelleOption()]);
  const [lignes, setLignes] = useState<LigneDevis[]>([{ libelle: service.nom, type: 'service', montant: '' }]);
  const [fraisDevis, setFraisDevis] = useState('');
  const [message, setMessageDevis] = useState('');
  const [acompte, setAcompte] = useState(String(service.acompteParDefaut));
  const [validite, setValidite] = useState(dansJours(3));
  const [envoi, setEnvoi] = useState(false);
  const [erreurs, setErreurs] = useState<Record<string, string[]>>({});
  const [echec, setEchec] = useState<string | null>(null);

  const pct = Math.min(100, entier(acompte));
  const erreur = (cle: string) => erreurs[cle]?.[0];
  const modifierOption = (i: number, modif: Partial<Option>) => setOptions((os) => os.map((o, j) => (j === i ? { ...o, ...modif } : o)));
  const modifierLigne = (i: number, modif: Partial<LigneDevis>) => setLignes((ls) => ls.map((l, j) => (j === i ? { ...l, ...modif } : l)));

  const choisirBien = (i: number, id: string) => {
    const b = biens.find((x) => x.id === id);
    modifierOption(i, b ? { bien: b.id, prix: String(b.prixClient), cout: String(b.prixPartenaire) } : { bien: null, cout: '' });
  };

  const sousBudget = (o: Option) => choix?.budgetMin != null && o.prix !== '' && entier(o.prix) < choix.budgetMin;
  const fraisOfficiels = lignes.filter((l) => l.type === 'frais_officiels').reduce((t, l) => t + entier(l.montant), 0);
  const prestationsDevis = lignes.filter((l) => l.type !== 'frais_officiels').reduce((t, l) => t + entier(l.montant), 0);
  const pret = devis ? prestationsDevis + fraisOfficiels > 0 : options.every((o) => entier(o.prix) > 0 && !sousBudget(o));

  const envoyer = async () => {
    setEnvoi(true);
    setErreurs({});
    setEchec(null);
    try {
      await api.post(`/equipe/demandes/${d.id}/propositions`, {
        service: service.id,
        acompte: entier(acompte),
        // Valable jusqu'à la fin de la journée choisie
        valableJusquau: `${validite}T23:59:00`,
        ...(devis
          ? {
              lignes: lignes.map((l) => ({ libelle: l.libelle.trim(), type: l.type, montant: l.montant === '' ? null : entier(l.montant) })),
              fraisGsf: fraisDevis === '' ? null : entier(fraisDevis),
              description: message.trim() || null,
            }
          : {
              options: options.map((o) => ({
                bien: o.bien,
                description: o.description.trim() || null,
                prixUnitaire: entier(o.prix),
                quantite: entier(o.quantite),
                coutPartenaire: o.bien && o.cout !== '' ? entier(o.cout) : null,
                fraisGsf: o.frais === '' ? null : entier(o.frais),
                marque: o.marque,
                serie: o.serie.trim() || null,
                lieu: o.lieu,
                adresse: o.adresse.trim() || null,
                carte: o.carte.trim() || null,
                photos: o.photos.map((p) => p.id),
              })),
            }),
      });
      router.back();
    } catch (e) {
      if (e instanceof ErreurApi && e.statut === 422) setErreurs(e.champs);
      setEchec(messageErreur(e));
      setEnvoi(false);
    }
  };

  return (
    <Ecran
      titre={devis ? 'Nouveau devis' : options.length > 1 ? `${options.length} propositions` : 'Nouvelle proposition'}
      sousTitre={`${service.nom} · ${d.numero}`}
      retour
      piedDePage={
        <Bouton
          titre={devis || options.length === 1 ? 'Envoyer au client' : `Envoyer les ${options.length} options au client`}
          icone="send"
          chargement={envoi}
          desactive={!pret}
          onPress={() => void envoyer()}
        />
      }
    >
      <Carte>
        <Text style={s.titre}>Ce que demande {d.client.nom}</Text>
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
      </Carte>
      {choix && <Regles choix={choix} unite={service.unite} />}

      {devis ? (
        <>
          <Groupe libelle="Lignes du devis">
            {lignes.map((l, i) => (
              <Carte key={i}>
                <Champ libelle={`Ligne ${i + 1}`} value={l.libelle} onChangeText={(v) => modifierLigne(i, { libelle: v })} placeholder="Ex. Visite et photos" />
                <Erreur texte={erreur(`lignes.${i}.libelle`)} />
                <Puces>
                  {TYPES_LIGNE.map((t) => (
                    <Puce key={t.type} libelle={t.libelle} actif={l.type === t.type} onPress={() => modifierLigne(i, { type: t.type })} />
                  ))}
                </Puces>
                <Champ libelle="Montant (F)" value={l.montant} onChangeText={(v) => modifierLigne(i, { montant: chiffres(v) })} keyboardType="number-pad" />
                <Erreur texte={erreur(`lignes.${i}.montant`)} />
                {lignes.length > 1 && <Bouton titre="Retirer la ligne" petit variante="discret" icone="trash-outline" onPress={() => setLignes((ls) => ls.filter((_, j) => j !== i))} />}
              </Carte>
            ))}
            <Erreur texte={erreur('lignes')} />
            <Bouton titre="Ajouter une ligne" petit variante="secondaire" icone="add" onPress={() => setLignes((ls) => [...ls, { libelle: '', type: 'service', montant: '' }])} />
          </Groupe>
          <Champ libelle="Frais de service GSF (F)" aide="Montant fixe selon le volume de la prestation, jamais un pourcentage." value={fraisDevis} onChangeText={(v) => setFraisDevis(chiffres(v))} keyboardType="number-pad" />
          <Erreur texte={erreur('fraisGsf')} />
          <Champ libelle="Message au client (facultatif)" multiline value={message} onChangeText={setMessageDevis} placeholder="Ex. délai de 5 jours après accord" />
          <Recap prestations={prestationsDevis} fraisOfficiels={fraisOfficiels} frais={entier(fraisDevis)} pct={pct} />
        </>
      ) : (
        <>
          {typeBien && !partenaires && <ActivityIndicator color={couleurs.marque} />}
          {ecartes.length > 0 && (
            <Petit>
              Écartés, car ils ne correspondent pas aux choix du client : {ecartes.map((b) => `${b.libelle.split(' · ')[0]} (${b.ecarts.join(', ')})`).join(' ; ')}.
            </Petit>
          )}
          {options.map((o, i) => {
            // Un bien ne se propose qu'une fois
            const dejaPris = options.filter((_, j) => j !== i).map((x) => x.bien);
            const choixBiens = [
              ...conformes.filter((b) => !dejaPris.includes(b.id)).map((b) => ({ id: b.id, libelle: `${b.libelle} · ${fcfa(b.prixClient)}` })),
              { id: AUTRE, libelle: typeBien ? 'Autre bien (à décrire)' : 'Décrire la proposition' },
            ];
            const prestation = entier(o.prix) * entier(o.quantite);
            const marge = o.bien && o.cout !== '' ? (entier(o.prix) - entier(o.cout)) * entier(o.quantite) : null;
            const auDessus = choix?.budgetMax != null && entier(o.prix) > choix.budgetMax;
            return (
              <Carte key={i}>
                <LigneVue>
                  <Text style={s.titre}>Option {i + 1}</Text>
                  {options.length > 1 && <Bouton titre="Retirer" petit variante="discret" icone="close" onPress={() => setOptions((os) => os.filter((_, j) => j !== i))} />}
                </LigneVue>
                {typeBien && (
                  <ChampSelection
                    libelle={typeBien === 'residences' ? 'Résidence' : 'Véhicule'}
                    valeur={o.bien ?? AUTRE}
                    options={choixBiens}
                    onChange={(id) => choisirBien(i, id)}
                  />
                )}
                <Erreur texte={erreur(`options.${i}.bien`)} />
                {typeBien === 'vehicules' && !o.bien && (
                  <>
                    <ChampSelection
                      libelle="Marque"
                      valeur={o.marque ?? ''}
                      options={[{ id: '', libelle: 'Choisir la marque' }, ...(partenaires?.marques ?? []).map((m) => ({ id: m, libelle: m }))]}
                      onChange={(m) => modifierOption(i, { marque: m || null })}
                    />
                    <Erreur texte={erreur(`options.${i}.marque`)} />
                    <Champ libelle="Série et année" value={o.serie} onChangeText={(v) => modifierOption(i, { serie: v })} placeholder="Ex. RAV4 2021" />
                    <Erreur texte={erreur(`options.${i}.serie`)} />
                  </>
                )}
                {typeBien === 'residences' && bien(o)?.lieu && (
                  <Petit>
                    Lieu : {bien(o)!.lieu}
                    {bien(o)!.adresse ? ` · ${bien(o)!.adresse}` : ''}
                  </Petit>
                )}
                {typeBien === 'residences' && !o.bien && (
                  <>
                    <ChampLieu libelle="Lieu de la résidence" valeur={o.lieu} zones={catalogue?.zones ?? []} onChange={(z) => modifierOption(i, { lieu: z })} />
                    <Erreur texte={erreur(`options.${i}.lieu`)} />
                    <Champ libelle="Localisation (quartier, rue, repère)" value={o.adresse} onChangeText={(v) => modifierOption(i, { adresse: v })} placeholder="Ex. Riviera 3, derrière la pharmacie Les Rosiers" />
                    <Erreur texte={erreur(`options.${i}.adresse`)} />
                  </>
                )}
                {typeBien === 'residences' && (
                  <>
                    <Champ
                      libelle="Lien de carte (facultatif)"
                      value={o.carte}
                      onChangeText={(v) => modifierOption(i, { carte: v.trim() })}
                      placeholder="Ex. lien Google Maps"
                      autoCapitalize="none"
                      keyboardType="url"
                    />
                    <Erreur texte={erreur(`options.${i}.carte`)} />
                  </>
                )}
                <Champ
                  libelle={o.bien ? 'Détails pour le client (facultatif)' : 'Description pour le client'}
                  multiline
                  value={o.description}
                  onChangeText={(v) => modifierOption(i, { description: v })}
                  placeholder={typeBien === 'vehicules' ? 'Ex. climatisé, boîte automatique, 5 places' : 'Ex. 2 chambres climatisées, piscine, gardien'}
                />
                <Erreur texte={erreur(`options.${i}.description`)} />
                {typeBien && (
                  <>
                    <ChampPhotos
                      libelle={typeBien === 'residences' ? 'Photos de la résidence' : 'Photos du véhicule'}
                      valeur={o.photos}
                      max={8}
                      onChange={(photos) => modifierOption(i, { photos })}
                    />
                    <Erreur texte={erreur(`options.${i}.photos`) ?? Object.entries(erreurs).find(([k]) => k.startsWith(`options.${i}.photos.`))?.[1][0]} />
                  </>
                )}
                <View style={s.deux}>
                  <View style={{ flex: 1 }}>
                    <Champ libelle={service.unite ? `Tarif / ${service.unite} (F)` : 'Tarif (F)'} value={o.prix} onChangeText={(v) => modifierOption(i, { prix: chiffres(v) })} keyboardType="number-pad" />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Champ
                      libelle={service.unite ? `${service.unite.charAt(0).toUpperCase()}${service.unite.slice(1)}s` : 'Quantité'}
                      value={o.quantite}
                      onChangeText={(v) => modifierOption(i, { quantite: chiffres(v) })}
                      keyboardType="number-pad"
                    />
                  </View>
                </View>
                {sousBudget(o) && <Erreur texte={`Sous le budget du client : au moins ${fcfa(choix!.budgetMin!)}${service.unite ? ` / ${service.unite}` : ''}.`} />}
                {auDessus && <Petit style={{ color: couleurs.attention }}>Au-dessus du budget du client (jusqu'à {fcfa(choix!.budgetMax!)}) : expliquez pourquoi dans la description.</Petit>}
                <Erreur texte={erreur(`options.${i}.prixUnitaire`) ?? erreur(`options.${i}.quantite`)} />
                {o.bien && (
                  <Champ
                    libelle={`Prix partenaire${service.unite ? ` / ${service.unite}` : ''} (F)`}
                    aide="Interne : jamais montré au client."
                    value={o.cout}
                    onChangeText={(v) => modifierOption(i, { cout: chiffres(v) })}
                    keyboardType="number-pad"
                  />
                )}
                <Champ libelle="Frais de service GSF (F)" aide="Montant fixe selon le volume, jamais un pourcentage." value={o.frais} onChangeText={(v) => modifierOption(i, { frais: chiffres(v) })} keyboardType="number-pad" />
                <Erreur texte={erreur(`options.${i}.fraisGsf`)} />
                <Recap prestations={prestation} fraisOfficiels={0} frais={entier(o.frais)} pct={pct} />
                {marge !== null && <Petit style={{ color: marge < 0 ? couleurs.urgRetard : couleurs.attention }}>Interne : marge sur le bien {fcfa(marge)}, plus les frais GSF.</Petit>}
              </Carte>
            );
          })}
          <Erreur texte={erreur('options')} />
          {options.length < MAX_OPTIONS && <Bouton titre="Ajouter une option" variante="secondaire" icone="add" onPress={() => setOptions((os) => [...os, nouvelleOption()])} />}
        </>
      )}

      <Champ libelle="Acompte (%)" aide={`${service.acompteParDefaut} % par défaut pour ce service.`} value={acompte} onChangeText={(v) => setAcompte(chiffres(v))} keyboardType="number-pad" />
      <Erreur texte={erreur('acompte')} />
      <ChampDate libelle="Valable jusqu'au" valeur={validite} onChange={setValidite} />
      <Erreur texte={erreur('valableJusquau')} />
      <Petit>Le prix partenaire et la marge ne sont jamais montrés au client.</Petit>
      {echec && <Note texte={echec} ton="retard" />}
    </Ecran>
  );
}

/** Ce que les propositions doivent respecter, d'après les choix du client. */
function Regles({ choix: c, unite }: { choix: ChoixClient; unite: string | null }) {
  const regles = [
    c.budgetMin != null && `Tarif d'au moins ${fcfa(c.budgetMin)}${unite ? ` / ${unite}` : ''}${c.budgetMax != null ? ` (budget jusqu'à ${fcfa(c.budgetMax)})` : ''}`,
    c.chambres != null && `${c.chambres} chambre${c.chambres > 1 ? 's' : ''} minimum`,
    c.personnes != null && `${c.personnes} personne${c.personnes > 1 ? 's' : ''} à loger`,
    c.equipements.length > 0 && `Avec ${c.equipements.join(', ').toLowerCase()}`,
    c.lieu && `À ${c.lieu}`,
    c.chauffeur && 'Avec chauffeur',
    c.categorie && `Type : ${c.categorie}`,
  ].filter(Boolean) as string[];
  if (regles.length === 0) return null;
  return <Note ton="marque" texte={`À respecter : ${regles.join(' · ')}.`} />;
}

/** Montants pour le client : total, à la commande (acompte + frais) et solde. */
function Recap({ prestations, fraisOfficiels, frais, pct }: { prestations: number; fraisOfficiels: number; frais: number; pct: number }) {
  const m = montantsProposition(prestations, fraisOfficiels, frais, pct);
  return (
    <View style={s.recap}>
      <LigneMontant libelle="Prestation" montant={fcfa(prestations)} />
      {fraisOfficiels > 0 && <LigneMontant libelle="Frais officiels" montant={fcfa(fraisOfficiels)} />}
      <LigneMontant libelle="Frais de service GSF" montant={fcfa(frais)} />
      <LigneMontant libelle="Total pour le client" montant={fcfa(m.total, ' FCFA')} total fort />
      <LigneMontant libelle={`À la commande (acompte ${pct} % + frais)`} montant={fcfa(m.aLaCommande)} discret />
      {m.solde > 0 && <LigneMontant libelle="Solde" montant={fcfa(m.solde)} discret />}
    </View>
  );
}

function Erreur({ texte }: { texte?: string }) {
  return texte ? <Text style={s.erreur}>{texte}</Text> : null;
}

const s = StyleSheet.create({
  titre: { fontSize: 15, fontWeight: '600', color: couleurs.texte, flex: 1 },
  deux: { flexDirection: 'row', gap: 10 },
  recap: { gap: 4, borderTopWidth: 1, borderTopColor: couleurs.bordure, paddingTop: 8 },
  erreur: { color: couleurs.urgRetard, fontSize: 13 },
});
