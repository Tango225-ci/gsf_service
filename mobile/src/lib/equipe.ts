import type { Ton } from '@/components/ui';
import { dateCourte, type Demande } from './demandes';
import { couleurs } from './theme';

/**
 * Demandes vues par l'équipe GSF (/api/equipe/demandes) : le coordinateur les voit toutes et les affecte,
 * l'agent ne voit que les siennes. Agents de l'équipe : /api/equipe/agents.
 */

export type TypeLigne = 'service' | 'option' | 'frais_officiels';

/** Proposition (option au choix) ou devis de l'agent, avec le coût partenaire réservé à l'équipe. */
export interface PropositionEquipe {
  id: string;
  libelle: string;
  statut: 'sent' | 'accepted' | 'declined' | 'expired' | 'withdrawn';
  description: string | null;
  bien: { type: 'residence' | 'vehicule'; nom: string; partenaire: boolean } | null;
  /** Véhicule hors partenaire. */
  marque: string | null;
  serie: string | null;
  /** Résidence : commune, quartier ou repère, lien de carte. */
  lieu: string | null;
  adresse: string | null;
  carte: string | null;
  photos: { id: string; url: string }[];
  prixUnitaire: number;
  quantite: number;
  total: number;
  fraisGsf: number;
  acompte: number;
  coutPartenaire: number | null;
  valableJusquau: string | null;
  envoyeeLe: string;
  lignes: { libelle: string; type: TypeLigne; montant: number }[];
}

export interface ChoixClient {
  /** Bas et haut de la tranche de budget, par unité : jamais proposer en dessous du bas. */
  budgetMin: number | null;
  budgetMax: number | null;
  chambres: number | null;
  personnes: number | null;
  equipements: string[];
  lieu: string | null;
  chauffeur: boolean;
  categorie: string | null;
}

export type ServiceEquipe = Omit<Demande['services'][number], 'propositions'> & {
  /** « nuit », « jour »… pour les services au prix unitaire. */
  unite: string | null;
  /** Encore sans proposition acceptée : l'agent peut proposer. */
  aProposer: boolean;
  /** Devis ligne par ligne plutôt qu'options au choix. */
  devisDetaille: boolean;
  acompteParDefaut: number;
  /** Ce que le client a choisi (résidence, véhicule) ; les propositions doivent le respecter. */
  choixClient: ChoixClient | null;
  propositions: PropositionEquipe[];
};

export interface DemandeEquipe extends Omit<Demande, 'agent' | 'suivi' | 'services'> {
  agent: { id: string; nom: string } | null;
  services: ServiceEquipe[];
  client: { nom: string; telephone: string | null; whatsapp: string | null; email: string | null; pays: string | null; ville: string | null };
  proche: { nom: string; telephone: string | null; lien: string | null; ville: string | null } | null;
  affectation: { note: string | null; par: string | null; le: string } | null;
  suivi?: { type: string; commentaire: string | null; date: string; visibleClient: boolean }[];
}

export interface AgentEquipe {
  id: string;
  nom: string;
  poste: string;
  competences: { slug: string; nom: string }[];
  zones: string[];
  /** Demandes en cours qui lui sont affectées. */
  dossiers: number;
  /** Compétent pour tous les services de la demande à affecter. */
  suggere: boolean;
}

/**
 * Situation d'une demande pour l'équipe, chacune avec sa couleur :
 * en retard (rouge), urgente (orange), délai proche sans réaction (jaune), nouvelle (bleu), en cours (noir).
 */
export type Urgence = 'retard' | 'urgente' | 'proche' | 'nouvelle' | 'enCours';

export const URGENCES: Record<Urgence, { ton: Ton; couleur: string; libelle: string }> = {
  retard: { ton: 'urgRetard', couleur: couleurs.urgRetard, libelle: 'En retard' },
  urgente: { ton: 'urgUrgente', couleur: couleurs.urgUrgente, libelle: 'Urgentes' },
  proche: { ton: 'urgProche', couleur: couleurs.urgProche, libelle: 'Délai proche' },
  nouvelle: { ton: 'urgNouvelle', couleur: couleurs.urgNouvelle, libelle: 'Nouvelles' },
  enCours: { ton: 'accent', couleur: couleurs.accent, libelle: 'En cours' },
};

/** Ordre d'affichage et des filtres : le plus pressant d'abord. */
export const ORDRE_URGENCES: Urgence[] = ['retard', 'urgente', 'proche', 'nouvelle', 'enCours'];

/** Délai, en jours, en dessous duquel une demande pas encore traitée est signalée « délai proche ». */
const DELAI_PROCHE = 3;

/** Date du jour au format ISO local (« 2026-12-13 »). */
function aujourdhui(decalage = 0): string {
  const d = new Date();
  d.setDate(d.getDate() + decalage);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/** Pas encore traitée : sans agent, ou affectée sans que l'agent ait avancé. */
const sansReaction = (d: DemandeEquipe) => d.statut === 'submitted' || d.statut === 'assigned';

/**
 * Situation d'une demande : échéance dépassée, échéance aujourd'hui ou demain, échéance dans
 * {@link DELAI_PROCHE} jours sans réaction, nouvelle sans réaction, sinon en cours.
 */
export function urgence(d: DemandeEquipe): { urgence: Urgence; badge: string } {
  if (d.echeance && d.echeance < aujourdhui()) return { urgence: 'retard', badge: 'En retard' };
  if (d.echeance === aujourdhui()) return { urgence: 'urgente', badge: "Aujourd'hui" };
  if (d.echeance === aujourdhui(1)) return { urgence: 'urgente', badge: 'Demain' };
  if (sansReaction(d) && d.echeance && d.echeance <= aujourdhui(DELAI_PROCHE)) return { urgence: 'proche', badge: `Le ${dateCourte(d.echeance).slice(0, 5)}` };
  if (sansReaction(d)) return { urgence: 'nouvelle', badge: 'Nouvelle' };
  return { urgence: 'enCours', badge: d.statutLibelle };
}

/** Une ligne sous le titre : services, date de début et lieu de vie du client. */
export function resumeEquipe(d: DemandeEquipe): string {
  const services = d.services.length > 1 ? d.services.map((s) => s.nom).join(', ') : null;
  const date = d.echeance ? `le ${dateCourte(d.echeance)}` : null;
  return [d.client.nom, services, date].filter(Boolean).join(' · ');
}

/** Lien WhatsApp à partir d'un numéro international (« +225 07 … » → wa.me/22507…). */
export const lienWhatsapp = (numero: string) => `https://wa.me/${numero.replace(/\D/g, '')}`;

/** Biens actifs des partenaires (/api/equipe/partenaires), avec le prix partenaire. */
export interface Partenaires {
  residences: { id: string; nom: string; partenaire: string; lieu: string | null; zone: string | null; adresse: string | null; chambres: number | null; capacite: number | null; equipements: string[]; prixClient: number; prixPartenaire: number; ecarts: string[] }[];
  /** Marques courantes, pour un véhicule hors partenaire. */
  marques: string[];
  vehicules: { id: string; nom: string; partenaire: string; categorie: string | null; places: number | null; chauffeur: boolean; prixClient: number; prixPartenaire: number; prixChauffeur: number | null; ecarts: string[] }[];
}

/** Libellé et couleur d'une proposition selon son statut ; envoyée mais périmée = expirée. */
export function etatProposition(p: PropositionEquipe): { libelle: string; ton: Ton } {
  if (p.statut === 'sent' && p.valableJusquau && Date.parse(p.valableJusquau) < Date.now()) return { libelle: 'Expirée', ton: 'neutre' };
  const etats: Record<PropositionEquipe['statut'], { libelle: string; ton: Ton }> = {
    sent: { libelle: 'Envoyée', ton: 'urgNouvelle' },
    accepted: { libelle: 'Acceptée', ton: 'ok' },
    declined: { libelle: 'Refusée', ton: 'neutre' },
    expired: { libelle: 'Expirée', ton: 'neutre' },
    withdrawn: { libelle: 'Retirée', ton: 'neutre' },
  };
  return etats[p.statut];
}

/**
 * Montants d'une proposition, comme au paiement (docs/SCHEMA-BDD.md § 9) : à la commande, l'acompte sur
 * les prestations, les frais officiels et les frais GSF en totalité ; le reste à l'arrivée ou à la livraison.
 */
export function montantsProposition(prestations: number, fraisOfficiels: number, fraisGsf: number, acompte: number) {
  const partAcompte = Math.round((prestations * acompte) / 100);
  return {
    total: prestations + fraisOfficiels + fraisGsf,
    aLaCommande: partAcompte + fraisOfficiels + fraisGsf,
    solde: prestations - partAcompte,
  };
}
