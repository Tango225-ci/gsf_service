import { Platform } from 'react-native';
import { api } from './api';
import type { Devise, Utilisateur } from './types';

/**
 * Connexion et inscription par code à 6 chiffres (SMS ou email), avec l'API Laravel.
 * En développement, le serveur renvoie aussi le code (`code_developpement`), affiché à l'écran
 * en attendant le fournisseur de SMS.
 */

export interface ReponseCode {
  inscrit?: boolean;
  canal?: 'sms' | 'email';
  code_developpement?: string;
}

export interface Connexion {
  jeton: string;
  utilisateur: Utilisateur;
}

export interface DonneesInscription {
  prenom: string;
  nom: string;
  telephone: string;
  email: string | null;
  pays_residence: string;
  devise: Devise;
  conditions_acceptees: boolean;
}

/** Inscription en attente de son code, gardée pour pouvoir le renvoyer. */
let inscriptionEnCours: DonneesInscription | null = null;

/** Nom de l'appareil, donné au jeton de connexion (visible côté serveur). */
const appareil = () => `App GSF (${Platform.OS})`;

/** Demande un code de connexion. `inscrit: false` : aucun compte pour ce numéro ou cet email. */
export const demanderCode = (identifiant: string) => api.post<ReponseCode>('/connexion/code', { identifiant });

export const verifierCode = (identifiant: string, code: string) =>
  api.post<Connexion>('/connexion/verifier', { identifiant, code, appareil: appareil() });

/** Envoie les informations d'inscription : le serveur envoie un code par SMS au numéro saisi. */
export async function inscrire(donnees: DonneesInscription) {
  const reponse = await api.post<ReponseCode & { telephone: string }>('/inscription', donnees);
  inscriptionEnCours = donnees;
  return reponse;
}

/** Renvoie le code d'inscription (mêmes informations). */
export async function renvoyerCodeInscription() {
  if (!inscriptionEnCours) throw new Error('Recommencez la création du compte.');
  return api.post<ReponseCode>('/inscription', inscriptionEnCours);
}

export async function confirmerInscription(telephone: string, code: string) {
  const reponse = await api.post<Connexion>('/inscription/confirmer', { identifiant: telephone, code, appareil: appareil() });
  inscriptionEnCours = null;
  return reponse;
}
