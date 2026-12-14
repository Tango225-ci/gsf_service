import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { ChampDate, ChampPeriode, dateLisible } from '@/components/Calendrier';
import { ChampPersonnes, type Personnes } from '@/components/Compteur';
import { ChampLieu } from '@/components/Selection';
import { Bouton, CaseACocher, Carte, Champ, ChoixLigne, Ecran, Groupe, LigneMontant, Ligne, Note, Petit, Puce, Puces } from '@/components/ui';
import { ErreurApi, messageErreur } from '@/lib/api';
import { useCatalogue, type Catalogue, type ChampFormulaire, type ServiceCatalogue } from '@/lib/catalogue';
import { duree, envoyerDemande, estimerLigne, PERSONNES_DEFAUT, reponsesPourApi, totaux, useLecture, type Bien, type SaisieService, type Valeur } from '@/lib/demandes';
import { fcfa } from '@/lib/format';
import { couleurs } from '@/lib/theme';

type Periode = { debut: string; fin: string };

/**
 * Maquettes client 3 et 7 : nouvelle demande. Le formulaire ne montre que les champs du service
 * choisi (catalogue de l'API). Pour un séjour, le client peut ajouter en bas un autre service
 * (véhicule, accueil à l'aéroport) : ses champs n'apparaissent qu'une fois ajouté, et les dates
 * du séjour ne sont demandées qu'une fois. Estimation en direct, recalculée par le serveur à l'envoi.
 */
export default function NouvelleDemande() {
  const { service: slug } = useLocalSearchParams<{ service: string }>();
  const { catalogue, service, erreur, recharger } = useCatalogue();
  const principal = service(slug ?? '');

  if (!principal) {
    return (
      <Ecran titre="Nouvelle demande" retour>
        {erreur ? (
          <>
            <Note texte={erreur} ton="retard" />
            <Bouton titre="Réessayer" variante="secondaire" onPress={() => void recharger()} />
          </>
        ) : catalogue ? (
          <Petit>Ce service n'est plus proposé.</Petit>
        ) : (
          <ActivityIndicator color={couleurs.marque} />
        )}
      </Ecran>
    );
  }

  const sejour = principal.categorie === 'sejour' ? (catalogue?.categories.find((c) => c.slug === 'sejour')?.services ?? []) : [];
  return <Formulaire principal={principal} ajoutables={sejour.filter((s) => s.slug !== principal.slug)} zones={catalogue?.zones ?? []} />;
}

function saisieVide(s: ServiceCatalogue): SaisieService {
  return { reponses: {}, formule: s.formules?.[0]?.id ?? null, options: [] };
}

const estPeriode = (v: Valeur | undefined): v is Periode => !!v && typeof v === 'object' && 'debut' in v;
const estPersonnes = (v: Valeur | undefined): v is Personnes => !!v && typeof v === 'object' && 'adultes' in v;

function Formulaire({ principal, ajoutables, zones }: { principal: ServiceCatalogue; ajoutables: ServiceCatalogue[]; zones: Catalogue['zones'] }) {
  const [ajoutes, setAjoutes] = useState<ServiceCatalogue[]>([]);
  const [saisies, setSaisies] = useState<Record<string, SaisieService>>({ [principal.slug]: saisieVide(principal) });
  const [erreurs, setErreurs] = useState<Record<string, string[]>>({});
  const [message, setMessage] = useState<string | null>(null);
  const [envoi, setEnvoi] = useState(false);
  const besoinTerrain = principal.champs.some((c) => c.type === 'terrain');
  const { donnees: biens } = useLecture<Bien[]>(besoinTerrain ? '/moi/biens' : null);

  const services = [principal, ...ajoutes];

  // Dates du séjour : saisies sur le premier service qui en demande, reprises par les suivants
  const avecDates = services.find((s) => s.champs.some((c) => c.type === 'periode'));
  const champDates = avecDates?.champs.find((c) => c.type === 'periode');
  const datesCommunes = avecDates && champDates ? saisies[avecDates.slug]?.reponses[champDates.cle] : undefined;

  /** Réponses d'un service, avec les dates communes pour les services ajoutés. */
  const reponsesDe = (s: ServiceCatalogue): Record<string, Valeur> => {
    const reponses = { ...saisies[s.slug].reponses };
    if (s !== avecDates && datesCommunes !== undefined) {
      for (const c of s.champs) if (c.type === 'periode') reponses[c.cle] = datesCommunes;
    }
    return reponses;
  };

  const lignes = services.map((s) => estimerLigne(s, { ...saisies[s.slug], reponses: reponsesDe(s) }));
  const t = totaux(lignes);
  const avecPrix = lignes.some((l) => !l.surDevis);

  const ajouter = (s: ServiceCatalogue) => {
    setAjoutes((x) => [...x, s]);
    setSaisies((x) => (x[s.slug] ? x : { ...x, [s.slug]: saisieVide(s) }));
  };
  const retirer = (s: ServiceCatalogue) => {
    setAjoutes((x) => x.filter((y) => y.slug !== s.slug));
    setErreurs({});
  };
  const modifier = (slugService: string, changement: Partial<SaisieService>) =>
    setSaisies((x) => ({ ...x, [slugService]: { ...x[slugService], ...changement } }));
  const repondre = (slugService: string, cle: string, v: Valeur) =>
    setSaisies((x) => ({ ...x, [slugService]: { ...x[slugService], reponses: { ...x[slugService].reponses, [cle]: v } } }));

  const erreurDe = (index: number, cle: string) => erreurs[`services.${index}.${cle}`]?.[0];

  const envoyer = async () => {
    setEnvoi(true);
    setMessage(null);
    setErreurs({});
    try {
      const demande = await envoyerDemande({
        services: services.map((s) => ({
          service: s.slug,
          reponses: reponsesPourApi(s, reponsesDe(s)),
          formule: saisies[s.slug].formule,
          options: saisies[s.slug].options,
        })),
      });
      router.replace({
        pathname: '/client/demande-envoyee',
        params: { id: demande.id, numero: demande.numero, complet: demande.montants.complet ? '1' : '0', acompte: String(demande.montants.acompte) },
      });
    } catch (e) {
      if (e instanceof ErreurApi && e.statut === 422) {
        setErreurs(e.champs);
        setMessage('Certaines informations sont à compléter : voir les messages en rouge.');
      } else {
        setMessage(messageErreur(e));
      }
    } finally {
      setEnvoi(false);
    }
  };

  const restants = ajoutables.filter((s) => !ajoutes.some((a) => a.slug === s.slug));

  return (
    <Ecran
      titre={principal.nom}
      sousTitre={ajoutes.length ? `+ ${ajoutes.map((s) => s.nom).join(', ')}` : undefined}
      retour
      piedDePage={
        <>
          {t.complet && t.total > 0 && <LigneMontant libelle="Total" montant={fcfa(t.total)} fort />}
          <Bouton titre="Envoyer ma demande" chargement={envoi} onPress={() => void envoyer()} />
        </>
      }
    >
      {services.map((s, index) => {
        const saisie = saisies[s.slug];
        const ajoute = index > 0;
        return (
          <View key={s.slug} style={[{ gap: 12 }, ajoute && st.blocAjoute]}>
            {ajoute && (
              <Ligne>
                <Text style={st.titreService}>{s.nom}</Text>
                <Bouton titre="Retirer" petit variante="discret" icone="close" onPress={() => retirer(s)} />
              </Ligne>
            )}
            {erreurDe(index, 'service') && <Erreur texte={erreurDe(index, 'service')} />}
            {s.champs.map((c) => {
              // Dates déjà demandées plus haut
              if (c.type === 'periode' && s !== avecDates) {
                return estPeriode(datesCommunes) && datesCommunes.debut && datesCommunes.fin ? (
                  <Petit key={c.cle}>{`Mêmes dates que ${avecDates?.nom.toLowerCase()} : ${dateLisible(datesCommunes.debut)} → ${dateLisible(datesCommunes.fin)}`}</Petit>
                ) : null;
              }
              return (
                <View key={c.cle} style={{ gap: 4 }}>
                  <ChampService champ={c} service={s} valeur={saisie.reponses[c.cle]} onChange={(v) => repondre(s.slug, c.cle, v)} zones={zones} biens={biens} />
                  {erreurDe(index, `reponses.${c.cle}`) && <Erreur texte={erreurDe(index, `reponses.${c.cle}`)} />}
                </View>
              );
            })}


            {s.formules && s.formules.length > 0 && (
              <Groupe libelle="Formule">
                {s.formules.map((f) => (
                  <ChoixLigne
                    key={f.id}
                    libelle={`${f.libelle}${f.capacite ? ` · ${f.capacite}` : ''} — ${fcfa(f.prix)}`}
                    actif={saisie.formule === f.id}
                    onPress={() => modifier(s.slug, { formule: f.id })}
                  />
                ))}
                {erreurDe(index, 'formule') && <Erreur texte={erreurDe(index, 'formule')} />}
              </Groupe>
            )}

            {s.options && s.options.length > 0 && (
              <Groupe libelle="Options">
                {s.options.map((o) => (
                  <CaseACocher
                    key={o.id}
                    libelle={`${o.libelle} (${o.montant === null ? 'sur devis' : `+ ${fcfa(o.montant)}`})`}
                    coche={saisie.options.includes(o.id)}
                    onPress={() =>
                      modifier(s.slug, { options: saisie.options.includes(o.id) ? saisie.options.filter((x) => x !== o.id) : [...saisie.options, o.id] })
                    }
                  />
                ))}
              </Groupe>
            )}

            {s.procurationRequise && (
              <Note texte="Procuration : GSF fait la démarche en votre nom. Vous la signerez dans l'app une fois la demande envoyée." />
            )}
          </View>
        );
      })}

      {restants.length > 0 && (
        <Groupe libelle="Ajouter à ce séjour (facultatif)">
          <Puces>
            {restants.map((s) => (
              <Bouton key={s.slug} titre={s.nom} petit variante="secondaire" icone="add" onPress={() => ajouter(s)} />
            ))}
          </Puces>
        </Groupe>
      )}

      {avecPrix && (
        <Carte>
          {lignes.map((l) => (
            <LigneMontant
              key={l.service.slug}
              libelle={l.surDevis ? `${l.service.nom} · sur proposition` : `${l.service.nom}${l.quantite > 1 ? ` × ${l.quantite}` : ''}`}
              montant={l.surDevis ? '—' : fcfa(l.montant)}
            />
          ))}
          {lignes.some((l) => l.fraisOfficiels > 0) && <LigneMontant libelle="Frais officiels" montant={fcfa(lignes.reduce((x, l) => x + l.fraisOfficiels, 0))} />}
          <LigneMontant libelle="Frais de service GSF" montant={fcfa(t.frais)} />
          <LigneMontant libelle={t.complet ? 'Total' : 'Total connu à ce jour'} montant={fcfa(t.total)} total fort />
          {t.solde > 0 && (
            <>
              <LigneMontant libelle="Acompte à la confirmation" montant={fcfa(t.acompte)} discret />
              <LigneMontant libelle="Solde" montant={fcfa(t.solde)} discret />
            </>
          )}
        </Carte>
      )}
      <Note
        ton="marque"
        texte={
          t.complet
            ? 'Votre agent confirme la demande, puis vous réglez le montant indiqué. Vous ne payez rien maintenant.'
            : 'GSF cherche pour vous et vous envoie des propositions avec le prix exact. Vous ne payez rien maintenant.'
        }
      />
      {message && <Note texte={message} ton="retard" />}
    </Ecran>
  );
}

function Erreur({ texte }: { texte?: string }) {
  return <Text style={st.erreur}>{texte}</Text>;
}

function ChampService({
  champ,
  service,
  valeur,
  onChange,
  zones,
  biens,
}: {
  champ: ChampFormulaire;
  service: ServiceCatalogue;
  valeur: Valeur | undefined;
  onChange: (v: Valeur) => void;
  zones: Catalogue['zones'];
  biens: Bien[] | null;
}) {
  const libelle = `${champ.libelle}${champ.requis ? '' : ' (facultatif)'}`;
  const texte = typeof valeur === 'string' ? valeur : '';

  switch (champ.type) {
    case 'choix':
      return (
        <Groupe libelle={libelle}>
          {champ.options?.map((o) => (
            <ChoixLigne key={o} libelle={o} actif={valeur === o} onPress={() => onChange(o)} />
          ))}
        </Groupe>
      );
    case 'choixMultiple': {
      const liste = Array.isArray(valeur) ? valeur : [];
      return (
        <Groupe libelle={libelle}>
          <Puces>
            {champ.options?.map((o) => (
              <Puce key={o} libelle={o} actif={liste.includes(o)} onPress={() => onChange(liste.includes(o) ? liste.filter((x) => x !== o) : [...liste, o])} />
            ))}
          </Puces>
        </Groupe>
      );
    }
    case 'zone':
      return <ChampLieu libelle={libelle} valeur={texte || null} zones={zones} onChange={onChange} />;
    case 'periode': {
      const p = estPeriode(valeur) ? valeur : { debut: '', fin: '' };
      const nombre = duree(p.debut, p.fin, service.unite);
      return (
        <ChampPeriode
          libelle={libelle}
          valeur={p}
          onChange={onChange}
          resume={nombre !== null ? `${nombre} ${service.unite ?? 'jour'}${nombre > 1 ? 's' : ''}` : null}
        />
      );
    }
    case 'personnes':
      return <ChampPersonnes libelle={libelle} valeur={estPersonnes(valeur) ? valeur : PERSONNES_DEFAUT} onChange={onChange} />;
    case 'date':
      return <ChampDate libelle={libelle} valeur={texte} avecHeure={/heure/i.test(champ.libelle)} onChange={onChange} />;
    case 'fichier':
      return (
        <Groupe libelle={libelle}>
          <Carte>
            <Petit>Vous enverrez ce document à votre agent une fois la demande envoyée.</Petit>
          </Carte>
        </Groupe>
      );
    case 'terrain':
      return (
        <Groupe libelle={libelle}>
          {biens === null && <ActivityIndicator color={couleurs.marque} />}
          {biens?.length === 0 && <Petit>Aucun terrain enregistré pour l'instant.</Petit>}
          {biens?.map((b) => (
            <ChoixLigne
              key={b.id}
              libelle={[b.libelle, b.zone?.nom ?? b.localite].filter(Boolean).join(' · ')}
              actif={valeur === b.id}
              onPress={() => onChange(valeur === b.id ? '' : b.id)}
            />
          ))}
          <Bouton titre="Ajouter un terrain" petit variante="discret" icone="add" onPress={() => router.push('/client/biens?ajout=1')} />
        </Groupe>
      );
    default:
      return (
        <Champ
          libelle={libelle}
          aide={champ.aide ?? undefined}
          placeholder={champ.type === 'vol' ? 'AF702' : undefined}
          autoCapitalize={champ.type === 'vol' ? 'characters' : 'sentences'}
          keyboardType={champ.type === 'nombre' ? 'number-pad' : 'default'}
          multiline={champ.cle === 'description'}
          value={texte}
          onChangeText={onChange}
        />
      );
  }
}

const st = StyleSheet.create({
  titreService: { fontSize: 17, fontWeight: '700', color: couleurs.marque, flex: 1 },
  blocAjoute: { borderTopWidth: 1, borderTopColor: couleurs.bordure, paddingTop: 16 },
  erreur: { fontSize: 13, color: couleurs.marque },
});
