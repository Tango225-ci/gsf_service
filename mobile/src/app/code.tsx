import { router, useLocalSearchParams } from 'expo-router';
import { useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { EcranConnexion, LienSousCarte } from '@/components/EcranConnexion';
import { Bouton, Note, Petit } from '@/components/ui';
import { messageErreur } from '@/lib/api';
import { confirmerInscription, demanderCode, renvoyerCodeInscription, verifierCode } from '@/lib/compte';
import { useSession } from '@/lib/session';
import { couleurs, rayons } from '@/lib/theme';

const LONGUEUR = 6;

/**
 * Saisie du code reçu par SMS ou email, pour se connecter ou pour confirmer un nouveau compte.
 * Paramètres : `vers` (numéro ou email), `canal` (sms ou email), `nouveau` (inscription),
 * `essai` (code renvoyé par le serveur en développement, affiché en attendant le fournisseur de SMS).
 */
export default function SaisieCode() {
  const params = useLocalSearchParams<{ vers: string; canal?: string; nouveau?: string; essai?: string }>();
  const vers = params.vers ?? '';
  const nouveau = Boolean(params.nouveau);
  const { ouvrirSession } = useSession();
  const [code, setCode] = useState('');
  const [codeDev, setCodeDev] = useState(params.essai);
  const [envoi, setEnvoi] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  const [info, setInfo] = useState<string | null>(null);
  const champ = useRef<React.ComponentRef<typeof TextInput>>(null);

  const valider = async () => {
    setEnvoi(true);
    setErreur(null);
    try {
      const { jeton, utilisateur } = nouveau ? await confirmerInscription(vers, code) : await verifierCode(vers, code);
      await ouvrirSession(jeton, utilisateur);
      router.replace('/');
    } catch (e) {
      setErreur(messageErreur(e));
      setCode('');
    } finally {
      setEnvoi(false);
    }
  };

  const renvoyer = async () => {
    setErreur(null);
    setCode('');
    try {
      const reponse = nouveau ? await renvoyerCodeInscription() : await demanderCode(vers);
      setCodeDev(reponse.code_developpement);
      setInfo('Un nouveau code vous a été envoyé.');
    } catch (e) {
      setErreur(messageErreur(e));
    }
  };

  return (
    <EcranConnexion
      titre={nouveau ? 'Confirmer mon compte' : 'Code de connexion'}
      retour
      apresCarte={<LienSousCarte texte="Pas reçu de code ?" lien="Renvoyer" onPress={() => void renvoyer()} />}
    >
      <Petit style={{ fontSize: 15, lineHeight: 22 }}>
        Saisissez le code à 6 chiffres envoyé {params.canal === 'email' ? 'par email' : 'par SMS'} à{' '}
        <Text style={{ color: couleurs.texte, fontWeight: '600' }}>{vers}</Text>. Il expire dans 10 minutes.
      </Petit>
      {codeDev && <Note texte={`Développement : le code est ${codeDev} (aucun SMS n'est encore envoyé).`} />}
      <Pressable onPress={() => champ.current?.focus()} style={s.cases} accessibilityLabel="Code à 6 chiffres">
        {Array.from({ length: LONGUEUR }).map((_, i) => (
          <View key={i} style={[s.case, i === code.length && s.caseActive]}>
            <Text style={s.chiffre}>{code[i] ?? ''}</Text>
          </View>
        ))}
      </Pressable>
      <TextInput
        ref={champ}
        value={code}
        onChangeText={(t) => {
          setCode(t.replace(/\D/g, '').slice(0, LONGUEUR));
          setErreur(null);
          setInfo(null);
        }}
        keyboardType="number-pad"
        autoFocus
        textContentType="oneTimeCode"
        autoComplete="one-time-code"
        style={s.cache}
      />
      {erreur && <Note texte={erreur} ton="retard" />}
      {info && !erreur && <Note texte={info} ton="neutre" />}
      <Bouton
        icone="arrow-forward"
        titre={nouveau ? 'Confirmer et entrer' : 'Se connecter'}
        desactive={code.length < LONGUEUR}
        chargement={envoi}
        onPress={() => void valider()}
      />
    </EcranConnexion>
  );
}

const s = StyleSheet.create({
  cases: { flexDirection: 'row', gap: 8, justifyContent: 'center', marginVertical: 4 },
  case: { width: 44, height: 56, borderRadius: rayons.moyen, borderWidth: 1, borderColor: couleurs.bordure, backgroundColor: couleurs.carte, alignItems: 'center', justifyContent: 'center' },
  caseActive: { borderColor: couleurs.marque, borderWidth: 2 },
  chiffre: { fontSize: 24, fontWeight: '700', color: couleurs.texte },
  cache: { position: 'absolute', opacity: 0, height: 1, width: 1 },
});
