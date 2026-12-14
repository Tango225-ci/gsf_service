import { useCallback, useEffect, useState } from 'react';
import type { ComponentProps } from 'react';
import type { Ionicons } from '@expo/vector-icons';
import { api, messageErreur } from './api';

/**
 * Catalogue des services, lu sur l'API (GET /api/catalogue) : catégories, services publiés avec leurs
 * tarifs et leurs formulaires, zones. Chargé une fois puis gardé en mémoire pendant la session.
 */

export type ModeTarif = 'fixe' | 'unite' | 'des' | 'devis';

export interface ChampFormulaire {
  cle: string;
  libelle: string;
  aide?: string | null;
  type: 'texte' | 'nombre' | 'date' | 'periode' | 'choix' | 'choixMultiple' | 'fichier' | 'vol' | 'zone' | 'terrain' | 'personnes';
  requis: boolean;
  options?: string[] | null;
}

export interface Formule {
  id: string;
  libelle: string;
  capacite: string | null;
  prix: number;
}

export interface OptionService {
  id: string;
  libelle: string;
  /** « devis » : cocher l'option fait passer la demande sur devis. */
  type: 'supplement' | 'case' | 'devis';
  montant: number | null;
}

export interface ServiceCatalogue {
  slug: string;
  nom: string;
  categorie: string;
  mode: ModeTarif;
  unite: string | null;
  /** Prix indicatif (« dès … »). */
  des: number | null;
  /** Frais de service GSF fixes (services sans proposition). Jamais un pourcentage. */
  fraisGsf: number | null;
  /** Acompte en %, null pour le prix fixe (payé en totalité à la commande). */
  acompte: number | null;
  description: string | null;
  inclus: string[] | null;
  bienRequis: boolean;
  procurationRequise: boolean;
  formules: Formule[] | null;
  options: OptionService[] | null;
  fraisOfficiels: { libelle: string; montant: number }[] | null;
  champs: ChampFormulaire[];
}

export interface CategorieCatalogue {
  slug: string;
  nom: string;
  services: ServiceCatalogue[];
}

export interface Catalogue {
  categories: CategorieCatalogue[];
  /** Villes (ville = null) et communes (ville = id de leur ville). */
  zones: { id: string; nom: string; ville: string | null }[];
}

type NomIcone = ComponentProps<typeof Ionicons>['name'];

/** Icône de chaque catégorie et des services mis en avant sur l'accueil. */
export const ICONES: Record<string, NomIcone> = {
  sejour: 'bed-outline',
  demarches: 'document-text-outline',
  foncier: 'map-outline',
  autre: 'help-circle-outline',
  'residence-meublee': 'bed-outline',
  'location-vehicule': 'car-outline',
  'accueil-aeroport': 'airplane-outline',
};

const enFcfa = (montant: number) => `${montant.toLocaleString('fr-FR').replace(/ | /g, ' ')} F`;

/** Prix affiché dans le catalogue : « dès 35 000 F / nuit », « 25 000 F / mois », « Sur devis ». */
export function prixAffiche(s: ServiceCatalogue): string {
  if (s.mode === 'devis' || !s.des) return 'Sur devis';
  const unite = s.unite ? ` / ${s.unite}` : '';
  return s.mode === 'unite' ? `${enFcfa(s.des)}${unite}` : `dès ${enFcfa(s.des)}${unite}`;
}

/** Prix indicatif d'une catégorie : le plus petit « dès » de ses services. */
export function prixCategorie(c: CategorieCatalogue): string {
  const prix = c.services.filter((s) => s.mode !== 'devis' && s.des).map((s) => s.des as number);
  return prix.length ? `dès ${enFcfa(Math.min(...prix))}` : 'Sur devis';
}

let enMemoire: Catalogue | null = null;
/** Lecture en cours, partagée par tous les écrans qui en ont besoin en même temps. */
let enCours: Promise<Catalogue> | null = null;

function charger(): Promise<Catalogue> {
  enCours ??= api
    .get<Catalogue>('/catalogue')
    .then((c) => (enMemoire = c))
    .finally(() => {
      enCours = null;
    });
  return enCours;
}

/** Catalogue chargé depuis l'API, gardé en mémoire. `recharger` force une nouvelle lecture. */
export function useCatalogue() {
  const [catalogue, setCatalogue] = useState<Catalogue | null>(enMemoire);
  const [erreur, setErreur] = useState<string | null>(null);

  const recharger = useCallback(async () => {
    setErreur(null);
    try {
      setCatalogue(await charger());
    } catch (e) {
      setErreur(messageErreur(e));
    }
  }, []);

  // Premier affichage : lecture du catalogue s'il n'est pas encore en mémoire
  useEffect(() => {
    if (enMemoire) return;
    let actif = true;
    charger()
      .then((c) => actif && setCatalogue(c))
      .catch((e) => actif && setErreur(messageErreur(e)));
    return () => {
      actif = false;
    };
  }, []);

  const services = catalogue?.categories.flatMap((c) => c.services) ?? [];

  return {
    catalogue,
    erreur,
    recharger,
    chargement: !catalogue && !erreur,
    categorie: (slug: string) => catalogue?.categories.find((c) => c.slug === slug),
    service: (slug: string) => services.find((s) => s.slug === slug),
  };
}

