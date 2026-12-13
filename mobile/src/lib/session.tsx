import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api, definirJeton, quandSessionExpiree } from './api';
import { stockage } from './stockage';
import type { Utilisateur } from './types';

const CLE_JETON = 'gsfservice.jeton';

interface Session {
  chargement: boolean;
  utilisateur: Utilisateur | null;
  /** Ouvre la session avec le jeton Sanctum reçu de l'API, après la saisie du code. */
  ouvrirSession(jeton: string, utilisateur: Utilisateur): Promise<void>;
  /** Déconnexion : le jeton est révoqué sur le serveur, puis effacé du téléphone. */
  deconnecter(): Promise<void>;
  /** Le compte a été supprimé : on oublie la session sans appeler le serveur. */
  oublierSession(): Promise<void>;
  rafraichir(): Promise<void>;
  /** Remplace le compte affiché (après une modification du profil). */
  mettreAJour(utilisateur: Utilisateur): void;
}

const ContexteSession = createContext<Session | null>(null);

export function FournisseurSession({ children }: { children: ReactNode }) {
  const [chargement, setChargement] = useState(true);
  const [utilisateur, setUtilisateur] = useState<Utilisateur | null>(null);

  const oublierSession = useCallback(async () => {
    definirJeton(null);
    setUtilisateur(null);
    await stockage.supprimer(CLE_JETON);
  }, []);

  const deconnecter = useCallback(async () => {
    try {
      await api.post('/deconnexion');
    } catch {
      /* serveur injoignable ou jeton déjà expiré : on se déconnecte quand même */
    }
    await oublierSession();
  }, [oublierSession]);

  const ouvrirSession = useCallback(async (jeton: string, u: Utilisateur) => {
    definirJeton(jeton);
    await stockage.ecrire(CLE_JETON, jeton);
    setUtilisateur(u);
  }, []);

  // Au lancement : reprendre la session enregistrée, si elle est encore valide
  useEffect(() => {
    quandSessionExpiree(() => void oublierSession());
    (async () => {
      try {
        const jeton = await stockage.lire(CLE_JETON);
        if (jeton) {
          definirJeton(jeton);
          setUtilisateur(await api.get<Utilisateur>('/moi'));
        }
      } catch {
        await oublierSession();
      } finally {
        setChargement(false);
      }
    })();
  }, [oublierSession]);

  const valeur = useMemo<Session>(
    () => ({
      chargement,
      utilisateur,
      ouvrirSession,
      deconnecter,
      oublierSession,
      async rafraichir() {
        setUtilisateur(await api.get<Utilisateur>('/moi'));
      },
      mettreAJour: setUtilisateur,
    }),
    [chargement, utilisateur, ouvrirSession, deconnecter, oublierSession],
  );

  return <ContexteSession.Provider value={valeur}>{children}</ContexteSession.Provider>;
}

export function useSession(): Session {
  const s = useContext(ContexteSession);
  if (!s) throw new Error('useSession doit être utilisé dans <FournisseurSession>');
  return s;
}
