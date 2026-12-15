import { Ionicons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import * as ImagePicker from 'expo-image-picker';
import { useState } from 'react';
import { ActivityIndicator, Alert, FlatList, Modal, Pressable, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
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

/** Rangée de photos protégées, en lecture. Un appui ouvre la photo en plein écran. */
export function RangeePhotos({ photos, taille = 84 }: { photos: Photo[]; taille?: number }) {
  const [ouverte, setOuverte] = useState<number | null>(null);
  if (photos.length === 0) return null;
  return (
    <>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={s.rangee}>
        {photos.map((p, i) => (
          <Pressable key={p.id} accessibilityRole="imagebutton" accessibilityLabel={`Agrandir la photo ${i + 1}`} onPress={() => setOuverte(i)}>
            <PhotoProtegee url={p.url} taille={taille} />
          </Pressable>
        ))}
      </ScrollView>
      {ouverte !== null && <VisionneusePhotos photos={photos} depart={ouverte} onFermer={() => setOuverte(null)} />}
    </>
  );
}

/** Photos en plein écran : on glisse pour passer de l'une à l'autre. */
function VisionneusePhotos({ photos, depart, onFermer }: { photos: Photo[]; depart: number; onFermer: () => void }) {
  const { width, height } = useWindowDimensions();
  const marges = useSafeAreaInsets();
  const [index, setIndex] = useState(depart);

  return (
    <Modal visible animationType="fade" transparent={false} onRequestClose={onFermer} supportedOrientations={['portrait', 'landscape']}>
      <View style={s.visionneuse}>
        <FlatList
          data={photos}
          keyExtractor={(p) => p.id}
          horizontal
          pagingEnabled
          showsHorizontalScrollIndicator={false}
          initialScrollIndex={depart}
          getItemLayout={(_, i) => ({ length: width, offset: width * i, index: i })}
          onMomentumScrollEnd={(e) => setIndex(Math.round(e.nativeEvent.contentOffset.x / width))}
          renderItem={({ item }) => (
            <Image source={{ uri: item.url, headers: enTetesConnexion() }} style={{ width, height }} contentFit="contain" />
          )}
        />
        <View style={[s.barre, { top: marges.top + 8 }]}>
          <Text style={s.compteur}>{photos.length > 1 ? `${index + 1} / ${photos.length}` : ''}</Text>
          <Pressable accessibilityRole="button" accessibilityLabel="Fermer" hitSlop={12} onPress={onFermer} style={s.fermer}>
            <Ionicons name="close" size={24} color="#FFFFFF" />
          </Pressable>
        </View>
      </View>
    </Modal>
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
  visionneuse: { flex: 1, backgroundColor: '#000000' },
  barre: { position: 'absolute', left: 16, right: 16, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  compteur: { color: '#FFFFFF', fontSize: 15, fontWeight: '600' },
  fermer: { backgroundColor: 'rgba(255,255,255,0.2)', borderRadius: 20, padding: 6 },
  enCours: { width: 84, height: 84, borderRadius: rayons.petit, backgroundColor: couleurs.fond, alignItems: 'center', justifyContent: 'center' },
});
