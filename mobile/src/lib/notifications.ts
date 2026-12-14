import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { api } from './api';

/** Une notification dans l'app : un changement d'une demande (prise en charge, proposition reçue…). */
export interface NotificationApp {
  id: string;
  /** demande : un changement de la demande ; message : un nouveau message dans son fil. */
  type: 'demande' | 'message';
  texte: string;
  demande: { id: string; numero: string; titre: string | null } | null;
  lue: boolean;
  le: string | null;
}

export interface ListeNotifications {
  nonLues: number;
  notifications: NotificationApp[];
}

/** Rafraîchissement du nombre de non lues tant que l'écran est affiché (en attendant le push, lot 6). */
const INTERVALLE = 60_000;

/** Nombre de notifications non lues, relu à l'affichage de l'écran puis chaque minute. */
export function useNonLues() {
  const [nonLues, setNonLues] = useState(0);

  useFocusEffect(
    useCallback(() => {
      let actif = true;
      const lire = () =>
        api
          .get<{ nonLues: number }>('/notifications/non-lues')
          .then((r) => actif && setNonLues(r.nonLues))
          .catch(() => undefined);
      void lire();
      const minuterie = setInterval(() => void lire(), INTERVALLE);
      return () => {
        actif = false;
        clearInterval(minuterie);
      };
    }, []),
  );

  return nonLues;
}
