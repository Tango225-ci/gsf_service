import { Ionicons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import * as ImagePicker from 'expo-image-picker';
import { useState } from 'react';
import { ActivityIndicator, Alert, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { enTetesConnexion, envoyerPhoto, messageErreur } from '@/lib/api';
import { couleurs, rayons } from '@/lib/theme';
import { Bouton, styles as ui } from './ui';

export interface Photo {
  id: string;
  url: string;
}

/** Une photo protégée (servie par /api/fichiers, derrière la connexion). */
export function PhotoProtegee({ url, taille = 84 }: { url: string; taille?: number }) {
  return <Image source={{ uri: url, headers: enTetesConnexion() }} style={{ width: taille, height: taille, borderRadius: rayons.petit, backgroundColor: couleurs.fond }} contentFit="cover" />;
}

/** Rangée de photos protégées, en lecture. */
export function RangeePhotos({ photos, taille = 84 }: { photos: Photo[]; taille?: number }) {
  if (photos.length === 0) return null;
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={s.rangee}>
      {photos.map((p) => (
        <PhotoProtegee key={p.id} url={p.url} taille={taille} />
      ))}
    </ScrollView>
  );
}

/**
 * Photos d'une proposition : choisies dans la galerie ou prises avec l'appareil, envoyées tout de suite
 * au serveur (POST /equipe/photos). La valeur est la liste des photos envoyées.
 */
export function ChampPhotos({ libelle, valeur, max, onChange }: { libelle: string; valeur: Photo[]; max: number; onChange: (photos: Photo[]) => void }) {
  const [envoi, setEnvoi] = useState(0);
  const restantes = max - valeur.length - envoi;

  const envoyer = async (fichiers: ImagePicker.ImagePickerAsset[]) => {
    setEnvoi((n) => n + fichiers.length);
    const envoyees: Photo[] = [];
    for (const f of fichiers) {
      try {
        envoyees.push(await envoyerPhoto('/equipe/photos', { uri: f.uri, nom: f.fileName ?? `photo-${Date.now()}.jpg`, type: f.mimeType ?? 'image/jpeg' }));
      } catch (e) {
        Alert.alert("Photo non envoyée", messageErreur(e));
      } finally {
        setEnvoi((n) => n - 1);
      }
    }
    onChange([...valeur, ...envoyees]);
  };

  const choisir = async () => {
    const r = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsMultipleSelection: true, selectionLimit: restantes, quality: 0.6 });
    if (!r.canceled) await envoyer(r.assets.slice(0, restantes));
  };

  const prendre = async () => {
    const permission = await ImagePicker.requestCameraPermissionsAsync();
    if (!permission.granted) {
      Alert.alert('Appareil photo', "Autorisez l'appareil photo dans les réglages du téléphone pour prendre une photo.");
      return;
    }
    const r = await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.6 });
    if (!r.canceled) await envoyer(r.assets.slice(0, 1));
  };

  return (
    <View style={ui.groupe}>
      <Text style={ui.libelle}>
        {libelle} ({valeur.length}/{max})
      </Text>
      {(valeur.length > 0 || envoi > 0) && (
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={s.rangee}>
          {valeur.map((p) => (
            <View key={p.id}>
              <PhotoProtegee url={p.url} />
              <Pressable accessibilityRole="button" accessibilityLabel="Retirer la photo" hitSlop={8} onPress={() => onChange(valeur.filter((x) => x.id !== p.id))} style={s.retirer}>
                <Ionicons name="close" size={14} color="#FFFFFF" />
              </Pressable>
            </View>
          ))}
          {Array.from({ length: envoi }, (_, i) => (
            <View key={`envoi-${i}`} style={s.enCours}>
              <ActivityIndicator color={couleurs.marque} />
            </View>
          ))}
        </ScrollView>
      )}
      {restantes > 0 && (
        <View style={s.boutons}>
          <Bouton titre="Galerie" petit variante="secondaire" icone="images-outline" onPress={() => void choisir()} />
          <Bouton titre="Prendre une photo" petit variante="secondaire" icone="camera-outline" onPress={() => void prendre()} />
        </View>
      )}
    </View>
  );
}

const s = StyleSheet.create({
  rangee: { gap: 8 },
  boutons: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  retirer: { position: 'absolute', top: 4, right: 4, backgroundColor: 'rgba(0,0,0,0.6)', borderRadius: 10, padding: 3 },
  enCours: { width: 84, height: 84, borderRadius: rayons.petit, backgroundColor: couleurs.fond, alignItems: 'center', justifyContent: 'center' },
});
