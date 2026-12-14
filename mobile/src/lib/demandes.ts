import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import type { Ton } from '@/components/ui';
import { api, messageErreur } from './api';
import type { ServiceCatalogue } from './catalogue';
import { couleurs } from './theme';

/**
 * Demandes du client (GET/POST /api/demandes) et « Mes biens » (/api/moi/biens).
 * Les montants affichés à la saisie sont une estimation : le serveur les recalcule à l'envoi.
 */

/** Une proposition de l'agent, vue par le client (jamais de prix partenaire). */
export interface PropositionClient {
  id: string;
  libelle: string;
  statut: 'sent' | 'accepted';
  /** Envoyée mais plus valable : le client ne peut plus l'accepter. */
  expiree: boolean;
  description: string | null;
  bien: { type: 'residence' | 'vehicule'; nom: string } | null;
  prixUnitaire: number;
  quantite: number;
  total: number;
  fraisGsf: number;
  acompte: number;
  valableJusquau: string | null;
  envoyeeLe: string;
  lieu: string | null;
  adresse: string | null;
  carte: string | null;
  marque: string | null;
  serie: string | null;
  photos: { id: string; url: string }[];
  lignes: { libelle: string; type: 'service' | 'option' | 'frais_officiels'; montant: number }[];
}

export interface Demande {
  id: string;
  numero: string;
  titre: string;
  statut: string;
  statutLibelle: string;
  enAttente: boolean;
  envoyeeLe: string | null;
  echeance: string | null;
  agent: { nom: string } | null;
  montants: { sousTotal: number; fraisGsf: number; total: number; acompte: number; solde: number; complet: boolean };
  services: {
    id: string;
    slug: string;
    nom: string;
    categorie: string;
    surDevis: boolean;
    montant: number;
    fraisOfficiels: number;
    debut: string | null;
    fin: string | null;
    quantite: number;
    formule: string | null;
    options: string[];
    terrain: { id: string; libelle: string } | null;
    reponses: { libelle: string; valeur: string }[];
    propositions: PropositionClient[];
    propositionAcceptee: string | null;
  }[];
  suivi?: { type: string; commentaire: string | null; date: string }[];
}

export type TitreBien = 'attestation_villageoise' | 'lettre_attribution' | 'acd' | 'titre_foncier' | 'aucun';

export interface Bien {
  id: string;
  libelle: string;
  type: 'terrain' | 'construction';
  zone: { id: string; nom: string } | null;
  localite: string | null;
  lot: string | null;
  ilot: string | null;
  surface: number | null;
  titre: TitreBien;
  notes: string | null;
  demandes: number;
}

export const LIBELLES_TITRE: Record<TitreBien, string> = {
  attestation_villageoise: 'Attestation villageoise',
  lettre_attribution: "Lettre d'attribution",
  acd: 'ACD',
  titre_foncier: 'Titre foncier',
  aucun: 'Aucun document',
};

/** Statuts d'une demande terminée (onglet « Terminées »). */
const TERMINES = ['completed', 'closed', 'cancelled', 'refunded'];

export const estTerminee = (d: Demande) => TERMINES.includes(d.statut);

/**
 * Couleur d'une demande pour le client : noir quand il doit agir, bleu tant qu'aucun agent ne l'a prise
 * en charge, vert une fois prise en charge, gris une fois terminée.
 */
export function tonDemande(d: Demande): Ton {
  if (estTerminee(d)) return 'neutre';
  if (d.enAttente || d.statut === 'proposals_sent') return 'accent';
  if (!d.agent) return 'urgNouvelle';
  return 'ok';
}

/** Couleur de la bande de la carte, assortie au badge. */
export function couleurDemande(d: Demande): string {
  const bandes: Partial<Record<Ton, string>> = { neutre: couleurs.bordure, accent: couleurs.accent, urgNouvelle: couleurs.urgNouvelle, ok: couleurs.ok };
  return bandes[tonDemande(d)] ?? couleurs.marque;
}

/** Texte du badge : ce que le client doit savoir d'abord. */
export function libelleDemande(d: Demande): string {
  if (d.enAttente) return 'À compléter';
  if (!d.agent && !estTerminee(d)) return "En attente d'un agent";
  return d.statutLibelle;
}

/** Résumé d'une ligne sous le titre d'une demande. */
export function resumeDemande(d: Demande): string {
  const services = d.services.length > 1 ? d.services.map((s) => s.nom).join(', ') : null;
  const date = d.echeance ? `le ${dateCourte(d.echeance)}` : null;
  return [services, date, d.agent ? `Agent : ${d.agent.nom}` : 'En attente d’un agent'].filter(Boolean).join(' · ');
}

/** « 2026-12-24 » → « 24/12/2026 ». */
export function dateCourte(iso: string): string {
  const [a, m, j] = iso.slice(0, 10).split('-');
  return `${j}/${m}/${a}`;
}

/** Date et heure lisibles d'un événement du suivi. */
export function dateHeure(iso: string): string {
  const d = new Date(iso);
  return `${d.toLocaleDateString('fr-FR')} à ${d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}`;
}

/** Nombre de nuits (ou de jours) entre deux dates ISO. */
export function duree(debut: string, fin: string, unite: string | null): number | null {
  if (!debut || !fin) return null;
  const nuits = Math.round((Date.parse(fin) - Date.parse(debut)) / 86_400_000);
  if (nuits < 0) return null;
  return Math.max(1, unite === 'jour' ? nuits + 1 : nuits);
}

export type Valeur = string | string[] | { debut: string; fin: string } | { adultes: number; enfants: number };

/** Ce que le client a saisi pour un service. */
export interface SaisieService {
  reponses: Record<string, Valeur>;
  formule: string | null;
  options: string[];
}

export interface LigneEstimation {
  service: ServiceCatalogue;
  /** Sur proposition ou sur devis : l'agent donnera le prix. */
  surDevis: boolean;
  montant: number;
  fraisOfficiels: number;
  frais: number;
  quantite: number;
  enTotalite: boolean;
  acompte: number;
}

/** Même calcul que le serveur (RequestPricing) pour une ligne de la demande. */
export function estimerLigne(service: ServiceCatalogue, saisie: SaisieService): LigneEstimation {
  const options = (service.options ?? []).filter((o) => saisie.options.includes(o.id));
  const surDevis = service.mode === 'des' || service.mode === 'devis' || options.some((o) => o.type === 'devis');
  const base = { service, surDevis, montant: 0, fraisOfficiels: 0, frais: 0, quantite: 1, enTotalite: service.mode === 'fixe', acompte: service.acompte ?? 30 };
  if (surDevis) return base;

  const prix = service.formules?.find((f) => f.id === saisie.formule)?.prix ?? service.des ?? 0;
  const extras = options.reduce((t, o) => t + (o.montant ?? 0), 0);
  let quantite = 1;
  if (service.mode === 'unite') {
    const champ = service.champs.find((c) => c.type === 'nombre');
    const saisi = champ ? Number(saisie.reponses[champ.cle]) : NaN;
    quantite = Number.isFinite(saisi) && saisi >= 1 ? Math.floor(saisi) : 1;
  }

  return {
    ...base,
    montant: (prix + extras) * quantite,
    fraisOfficiels: (service.fraisOfficiels ?? []).reduce((t, f) => t + f.montant, 0),
    frais: service.fraisGsf ?? 0,
    quantite,
  };
}

/** Totaux : prix fixe, frais officiels et frais GSF avec l'acompte ; le solde ne porte que sur l'unité. */
export function totaux(lignes: LigneEstimation[]) {
  let sousTotal = 0;
  let frais = 0;
  let acompte = 0;
  let solde = 0;
  for (const l of lignes) {
    sousTotal += l.montant + l.fraisOfficiels;
    frais += l.frais;
    if (l.enTotalite) {
      acompte += l.montant + l.fraisOfficiels;
    } else {
      const part = Math.round((l.montant * l.acompte) / 100);
      acompte += part + l.fraisOfficiels;
      solde += l.montant - part;
    }
  }
  return { sousTotal, frais, total: sousTotal + frais, acompte: acompte + frais, solde, complet: !lignes.some((l) => l.surDevis) };
}

export const PERSONNES_DEFAUT = { adultes: 1, enfants: 0 };

/** Réponses prêtes pour l'API : nombres en nombres, champs vides retirés (les dates sont déjà en ISO). */
export function reponsesPourApi(service: ServiceCatalogue, reponses: Record<string, Valeur>): Record<string, unknown> {
  const resultat: Record<string, unknown> = {};
  for (const champ of service.champs) {
    // Personnes : le compteur affiche 1 adulte tant que le client n'y a pas touché
    const v = reponses[champ.cle] ?? (champ.type === 'personnes' ? PERSONNES_DEFAUT : undefined);
    if (v === undefined || v === '' || (Array.isArray(v) && v.length === 0)) continue;
    if (champ.type === 'periode' && typeof v === 'object' && 'debut' in v) {
      if (!v.debut && !v.fin) continue;
      resultat[champ.cle] = v;
    } else if (champ.type === 'nombre' && typeof v === 'string') {
      resultat[champ.cle] = Number(v);
    } else {
      resultat[champ.cle] = v;
    }
  }
  return resultat;
}

export const envoyerDemande = (corps: { services: { service: string; reponses: Record<string, unknown>; formule: string | null; options: string[] }[] }) =>
  api.post<Demande>('/demandes', corps);

/**
 * Lecture d'une ressource de l'API, relue chaque fois que l'écran reprend la main
 * (retour depuis un autre écran).
 */
export function useLecture<T>(chemin: string | null) {
  const [donnees, setDonnees] = useState<T | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      if (!chemin) return;
      let actif = true;
      api
        .get<T>(chemin)
        .then((d) => {
          if (!actif) return;
          setDonnees(d);
          setErreur(null);
        })
        .catch((e) => actif && setErreur(messageErreur(e)));
      return () => {
        actif = false;
      };
    }, [chemin]),
  );

  // remplacer : met à jour l'écran avec la réponse d'une action (ex. après un retrait), sans recharger
  return { donnees, erreur, chargement: donnees === null && erreur === null, remplacer: setDonnees };
}

/** Prestations qui attendent le choix du client : sur proposition, aucune acceptée. */
export const servicesAChoisir = (d: Demande) => d.services.filter((s) => s.surDevis && !s.propositionAcceptee);

/** Propositions que le client peut encore accepter. */
export const propositionsOuvertes = (d: Demande) => servicesAChoisir(d).flatMap((s) => s.propositions.filter((p) => p.statut === 'sent' && !p.expiree));

/** Prestations, frais officiels d'une proposition (lignes « frais officiels » d'un devis, comprises dans le total). */
export function partsProposition(p: PropositionClient) {
  const fraisOfficiels = p.lignes.filter((l) => l.type === 'frais_officiels').reduce((t, l) => t + l.montant, 0);
  return { prestations: p.total - fraisOfficiels, fraisOfficiels };
}
