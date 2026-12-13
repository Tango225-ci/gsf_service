/** Rôles qui utilisent l'app mobile. Les managers et admins utilisent le back-office web. */
export type RoleApp = 'client' | 'agent' | 'coordinateur';

/** Devise affichée à côté des FCFA. « XOF » : FCFA seulement. */
export type Devise = 'XOF' | 'EUR' | 'USD' | 'CAD';

/** Profil propre aux clients. */
export interface ProfilClient {
  pays_residence: string | null;
  ville: string | null;
  devise: Devise;
  whatsapp: string | null;
}

/** Le compte connecté, tel que l'API le renvoie (GET /api/moi). */
export interface Utilisateur {
  id: string;
  prenom: string;
  nom: string;
  telephone: string | null;
  email: string | null;
  langue: 'fr' | 'en';
  role: RoleApp;
  /** Clients uniquement. */
  profil: ProfilClient | null;
}

/** Un proche du client sur place (reçoit un document, accueille un agent…). */
export interface Proche {
  id: string;
  nom_complet: string;
  telephone: string | null;
  relation: string | null;
  ville: string | null;
}
