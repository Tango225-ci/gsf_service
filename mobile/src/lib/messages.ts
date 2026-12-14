import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { api, messageErreur } from './api';

/** Un fil de discussion : un par demande, entre le client et l'équipe GSF. */
export interface Conversation {
  /** Id de la demande. */
  id: string;
  numero: string;
  titre: string | null;
  /** L'autre partie : l'agent (ou « GSF Service ») pour le client, le client pour l'équipe. */
  avec: string;
  dernier: { texte: string | null; deMoi: boolean; le: string | null } | null;
  nonLus: number;
}

export interface MessageFil {
  id: string;
  texte: string | null;
  deMoi: boolean;
  duClient: boolean;
  auteur: string | null;
  lu: boolean;
  le: string | null;
}

export interface Fil {
  demande: { id: string; numero: string; titre: string | null };
  avec: string;
  messages: MessageFil[];
}

/**
 * Lecture régulière tant que l'écran est affiché, en attendant le temps réel (Reverb, tâche 6.4).
 * `remplacer` met l'écran à jour avec la réponse d'un envoi.
 */
export function useLectureReguliere<T>(chemin: string, intervalle: number) {
  const [donnees, setDonnees] = useState<T | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      let actif = true;
      const lire = () =>
        api
          .get<T>(chemin)
          .then((d) => {
            if (!actif) return;
            setDonnees(d);
            setErreur(null);
          })
          .catch((e) => actif && setErreur(messageErreur(e)));
      void lire();
      const minuterie = setInterval(() => void lire(), intervalle);
      return () => {
        actif = false;
        clearInterval(minuterie);
      };
    }, [chemin, intervalle]),
  );

  return { donnees, erreur, remplacer: setDonnees };
}

/** Heure d'un message : « 14:32 » aujourd'hui, sinon « 12/12 14:32 ». */
export function heureMessage(iso: string | null): string {
  if (!iso) return '';
  const d = new Date(iso);
  const heure = d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
  return d.toDateString() === new Date().toDateString() ? heure : `${d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' })} ${heure}`;
}
