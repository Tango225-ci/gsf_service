import Constants from 'expo-constants';
import { Platform } from 'react-native';

/**
 * Adresse de l'API Laravel :
 * - EXPO_PUBLIC_API_URL si elle est définie (production) ;
 * - sinon, en développement, le PC qui fait tourner Expo (même Wi-Fi), port 8000
 *   (`php artisan serve --host=0.0.0.0` dans le dossier server).
 */
function adresseApi(): string {
  const configuree = process.env.EXPO_PUBLIC_API_URL;
  if (configuree) return configuree.replace(/\/$/, '');
  const hote = Constants.expoConfig?.hostUri?.split(':')[0];
  return `http://${hote ?? 'localhost'}:8000`;
}

export const URL_API = adresseApi();

export class ErreurApi extends Error {
  constructor(
    public statut: number,
    message: string,
    /** Erreurs de validation renvoyées par Laravel, par champ. */
    public champs: Record<string, string[]> = {},
  ) {
    super(message);
  }
}

let jetonCourant: string | null = null;
let surSessionExpiree: (() => void) | null = null;

export function definirJeton(jeton: string | null) {
  jetonCourant = jeton;
}

export function quandSessionExpiree(fn: () => void) {
  surSessionExpiree = fn;
}

type Methode = 'GET' | 'POST' | 'PATCH' | 'DELETE';

async function requete<T>(methode: Methode, chemin: string, corps?: unknown): Promise<T> {
  let reponse: Response;
  try {
    reponse = await fetch(`${URL_API}/api${chemin}`, {
      method: methode,
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        ...(jetonCourant ? { Authorization: `Bearer ${jetonCourant}` } : {}),
      },
      body: corps === undefined ? undefined : JSON.stringify(corps),
    });
  } catch {
    throw new ErreurApi(0, `Serveur injoignable (${URL_API}). Vérifiez que le PC et le téléphone sont sur le même Wi-Fi.`);
  }

  if (reponse.status === 204) return undefined as T;
  const donnees = await reponse.json().catch(() => ({}));
  if (!reponse.ok) {
    if (reponse.status === 401 && jetonCourant) surSessionExpiree?.();
    // Erreur de validation Laravel (422) : { message, errors: { champ: [messages] } }
    const champs: Record<string, string[]> = donnees.errors ?? {};
    const premier = Object.values(champs)[0]?.[0];
    throw new ErreurApi(reponse.status, premier ?? donnees.message ?? `Erreur ${reponse.status}`, champs);
  }
  return donnees as T;
}

export const api = {
  get: <T>(chemin: string) => requete<T>('GET', chemin),
  post: <T>(chemin: string, corps?: unknown) => requete<T>('POST', chemin, corps ?? {}),
  patch: <T>(chemin: string, corps: unknown) => requete<T>('PATCH', chemin, corps),
  delete: <T = void>(chemin: string) => requete<T>('DELETE', chemin),
};

export const messageErreur = (e: unknown) => (e instanceof Error ? e.message : 'Une erreur est survenue');

/** En-tête de connexion, pour afficher une image protégée (photos servies par /api/fichiers). */
export const enTetesConnexion = (): Record<string, string> => (jetonCourant ? { Authorization: `Bearer ${jetonCourant}` } : {});

/**
 * Envoi d'une photo prise ou choisie sur le téléphone (POST multipart). Retourne son id, à joindre ensuite
 * à une proposition, et son adresse.
 *
 * Passe par XMLHttpRequest et non par fetch : depuis le SDK 58, fetch est celui d'Expo (expo/fetch),
 * qui refuse les fichiers locaux { uri, name, type } dans un FormData. XMLHttpRequest, lui, utilise
 * le réseau natif de React Native qui lit le fichier sur le téléphone.
 */
export async function envoyerPhoto(chemin: string, photo: { uri: string; nom: string; type: string }): Promise<{ id: string; url: string }> {
  const corps = new FormData();
  if (Platform.OS === 'web') {
    // Navigateur : la photo choisie est une adresse blob: ou data:, à lire en Blob
    corps.append('photo', await (await fetch(photo.uri)).blob(), photo.nom);
  } else {
    corps.append('photo', { uri: photo.uri, name: photo.nom, type: photo.type } as unknown as Blob);
  }

  const { statut, donnees } = await new Promise<{ statut: number; donnees: Record<string, unknown> }>((resoudre, rejeter) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', `${URL_API}/api${chemin}`);
    xhr.setRequestHeader('Accept', 'application/json');
    for (const [nom, valeur] of Object.entries(enTetesConnexion())) xhr.setRequestHeader(nom, valeur);
    xhr.timeout = 60_000;
    xhr.onload = () => {
      let json: Record<string, unknown> = {};
      try {
        json = JSON.parse(xhr.responseText) as Record<string, unknown>;
      } catch {
        // Réponse vide ou pas en JSON : on garde le code HTTP
      }
      resoudre({ statut: xhr.status, donnees: json });
    };
    xhr.onerror = () => rejeter(new ErreurApi(0, `Serveur injoignable (${URL_API}). Vérifiez que le PC et le téléphone sont sur le même Wi-Fi.`));
    xhr.ontimeout = () => rejeter(new ErreurApi(0, "L'envoi de la photo a pris trop de temps. Réessayez avec une connexion plus stable."));
    xhr.send(corps);
  });

  if (statut < 200 || statut >= 300) {
    const premier = Object.values((donnees.errors ?? {}) as Record<string, string[]>)[0]?.[0];
    throw new ErreurApi(statut, premier ?? (donnees.message as string | undefined) ?? `Erreur ${statut}`);
  }
  return donnees as unknown as { id: string; url: string };
}
