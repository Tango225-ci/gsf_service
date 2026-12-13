import { Ionicons } from '@expo/vector-icons';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { api, messageErreur } from '@/lib/api';
import { LIBELLES_DEVISE } from '@/lib/format';
import { useSession } from '@/lib/session';
import { couleurs } from '@/lib/theme';
import type { Proche, RoleApp } from '@/lib/types';
import { Avatar, Badge, Bouton, Carte, Ecran, Note, Petit, type NomIcone } from './ui';

const LIBELLES_ROLE: Record<RoleApp, string> = { client: 'Client', agent: 'Agent GSF', coordinateur: 'Coordinateur' };

/** Profil, commun aux trois rôles, avec des lignes propres à chacun. */
export function EcranProfil() {
  const { utilisateur, deconnecter, oublierSession } = useSession();
  const [proches, setProches] = useState<Proche[] | null>(null);
  const [suppression, setSuppression] = useState(false);
  const [envoi, setEnvoi] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  const client = utilisateur?.role === 'client';

  // Nombre de proches, rechargé à chaque retour sur l'écran
  useFocusEffect(
    useCallback(() => {
      if (!client) return;
      api.get<Proche[]>('/moi/proches').then(setProches).catch(() => setProches(null));
    }, [client]),
  );

  if (!utilisateur) return null;
  const nom = `${utilisateur.prenom} ${utilisateur.nom}`;
  const profil = utilisateur.profil;

  const supprimerCompte = async () => {
    setEnvoi(true);
    setErreur(null);
    try {
      await api.delete('/moi');
      await oublierSession();
    } catch (e) {
      setErreur(messageErreur(e));
      setEnvoi(false);
    }
  };

  return (
    <Ecran titre="Profil">
      <Carte>
        <View style={s.identite}>
          <Avatar nom={nom} taille={56} />
          <View style={{ flex: 1, gap: 4 }}>
            <Text style={s.nom}>{nom}</Text>
            <Petit>{[utilisateur.telephone, utilisateur.email].filter(Boolean).join(' · ')}</Petit>
            <Badge texte={LIBELLES_ROLE[utilisateur.role]} />
          </View>
        </View>
      </Carte>

      <Carte style={{ padding: 0, gap: 0 }}>
        {client ? (
          <>
            <LigneProfil
              icone="person-outline"
              libelle="Mes informations"
              valeur={[profil?.ville, profil?.pays_residence].filter(Boolean).join(', ')}
              onPress={() => router.push('/client/modifier-profil')}
            />
            <LigneProfil icone="map-outline" libelle="Mes biens" valeur="2 terrains" onPress={() => router.push('/client/biens')} />
            <LigneProfil
              icone="people-outline"
              libelle="Mes proches sur place"
              valeur={proches === null ? undefined : proches.length === 0 ? 'Aucun' : `${proches.length} proche${proches.length > 1 ? 's' : ''}`}
              onPress={() => router.push('/client/proches')}
            />
            <LigneProfil
              icone="cash-outline"
              libelle="Devise affichée"
              valeur={profil ? LIBELLES_DEVISE[profil.devise] : undefined}
              onPress={() => router.push('/client/modifier-profil')}
            />
          </>
        ) : (
          <>
            <LigneProfil icone="briefcase-outline" libelle="Compétences" valeur={utilisateur.role === 'agent' ? 'Séjour, démarches' : 'Toutes'} />
            <LigneProfil icone="location-outline" libelle="Zones" valeur="Cocody, Plateau" />
          </>
        )}
        <LigneProfil icone="language-outline" libelle="Langue" valeur={utilisateur.langue === 'en' ? 'English' : 'Français'} />
        <LigneProfil icone="notifications-outline" libelle="Notifications" valeur="Activées" />
        <LigneProfil icone="shield-checkmark-outline" libelle="Confidentialité" dernier />
      </Carte>

      <Bouton titre="Se déconnecter" variante="secondaire" icone="log-out-outline" onPress={() => void deconnecter()} />

      {client &&
        (suppression ? (
          <Carte style={s.suppression}>
            <View style={s.suppressionTete}>
              <Ionicons name="warning-outline" size={20} color={couleurs.retard} />
              <Text style={s.suppressionTitre}>Supprimer définitivement votre compte ?</Text>
            </View>
            <Petit>
              Vos informations personnelles et vos proches seront effacés, et vous serez déconnecté. Vos demandes passées sont gardées sans votre nom, pour la
              comptabilité de GSF. Cette action est irréversible.
            </Petit>
            {erreur && <Note texte={erreur} ton="retard" />}
            <Bouton titre="Oui, supprimer mon compte" icone="trash-outline" chargement={envoi} onPress={() => void supprimerCompte()} style={s.boutonDanger} />
            <Bouton titre="Annuler" variante="discret" petit onPress={() => setSuppression(false)} />
          </Carte>
        ) : (
          <Bouton titre="Supprimer mon compte" variante="discret" petit onPress={() => setSuppression(true)} />
        ))}
    </Ecran>
  );
}

function LigneProfil({ icone, libelle, valeur, onPress, dernier = false }: { icone: NomIcone; libelle: string; valeur?: string; onPress?: () => void; dernier?: boolean }) {
  return (
    <Pressable accessibilityRole="button" onPress={onPress} style={({ pressed }) => [s.ligne, !dernier && s.separateur, pressed && { opacity: 0.7 }]}>
      <Ionicons name={icone} size={20} color={couleurs.marque} />
      <Text style={s.libelle}>{libelle}</Text>
      {valeur ? <Text style={s.valeur} numberOfLines={1}>{valeur}</Text> : null}
      <Ionicons name="chevron-forward" size={18} color={couleurs.gris} />
    </Pressable>
  );
}

const s = StyleSheet.create({
  identite: { flexDirection: 'row', alignItems: 'center', gap: 14 },
  nom: { fontSize: 18, fontWeight: '600', color: couleurs.texte },
  ligne: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 52, paddingHorizontal: 14 },
  separateur: { borderBottomWidth: 1, borderBottomColor: couleurs.bordure },
  libelle: { flex: 1, fontSize: 15, color: couleurs.texte },
  valeur: { fontSize: 14, color: couleurs.discret, maxWidth: '45%' },
  suppression: { borderColor: couleurs.retard, borderWidth: 1, gap: 10 },
  suppressionTete: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  suppressionTitre: { flex: 1, fontSize: 16, fontWeight: '700', color: couleurs.texte },
  boutonDanger: { backgroundColor: couleurs.retard, borderColor: couleurs.retard },
});
