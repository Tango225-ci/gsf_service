import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { Catalogue } from '@/lib/catalogue';
import { couleurs, rayons } from '@/lib/theme';
import { Bouton, styles as ui } from './ui';

/** Liste déroulante : un champ qui ouvre la liste des choix. */
export function ChampSelection({
  libelle,
  valeur,
  options,
  onChange,
  placeholder = 'Choisir',
}: {
  libelle: string;
  valeur: string | null;
  options: { id: string; libelle: string }[];
  onChange: (id: string) => void;
  placeholder?: string;
}) {
  const [ouvert, setOuvert] = useState(false);
  const choisi = options.find((o) => o.id === valeur);

  return (
    <View style={ui.groupe}>
      <Text style={ui.libelle}>{libelle}</Text>
      <Pressable accessibilityRole="button" accessibilityLabel={libelle} onPress={() => setOuvert(true)} style={[ui.champ, s.declencheur]}>
        <Text style={[s.valeur, !choisi && { color: couleurs.gris }]} numberOfLines={1}>
          {choisi?.libelle ?? placeholder}
        </Text>
        <Ionicons name="chevron-down" size={18} color={couleurs.discret} />
      </Pressable>
      {ouvert && (
        <Modal transparent animationType="fade" onRequestClose={() => setOuvert(false)}>
          <Pressable style={s.voile} onPress={() => setOuvert(false)}>
            <Pressable style={s.fenetre} onPress={() => {}}>
              <Text style={s.titre}>{libelle}</Text>
              <ScrollView>
                {options.map((o) => (
                  <Pressable
                    key={o.id}
                    accessibilityRole="button"
                    onPress={() => {
                      onChange(o.id);
                      setOuvert(false);
                    }}
                    style={({ pressed }) => [s.option, pressed && { backgroundColor: couleurs.fond }]}
                  >
                    <Text style={[s.optionTexte, o.id === valeur && s.optionChoisie]}>{o.libelle}</Text>
                    {o.id === valeur && <Ionicons name="checkmark" size={20} color={couleurs.marque} />}
                  </Pressable>
                ))}
              </ScrollView>
              <Bouton titre="Fermer" variante="discret" onPress={() => setOuvert(false)} />
            </Pressable>
          </Pressable>
        </Modal>
      )}
    </View>
  );
}

/** « Abidjan · Cocody » → « Cocody ». */
const nomCommune = (nom: string) => nom.split(' · ').pop() ?? nom;

/**
 * Lieu en deux listes : la ville, puis la commune quand la ville en a (Abidjan).
 * La valeur est l'id de la commune, ou celui de la ville si aucune commune n'est choisie.
 */
export function ChampLieu({
  libelle,
  valeur,
  zones,
  onChange,
}: {
  libelle: string;
  valeur: string | null;
  zones: Catalogue['zones'];
  onChange: (id: string) => void;
}) {
  const zone = zones.find((z) => z.id === valeur);
  const ville = zone ? (zone.ville ?? zone.id) : null;
  const villes = zones.filter((z) => !z.ville);
  const communes = zones.filter((z) => ville && z.ville === ville);

  return (
    <View style={s.lieu}>
      <Text style={s.titreLieu}>{libelle}</Text>
      <ChampSelection libelle="Ville" valeur={ville} options={villes.map((v) => ({ id: v.id, libelle: v.nom }))} onChange={onChange} placeholder="Choisir la ville" />
      {communes.length > 0 && ville && (
        <ChampSelection
          libelle="Commune"
          valeur={zone?.ville ? zone.id : ville}
          options={[{ id: ville, libelle: 'Toutes les communes' }, ...communes.map((c) => ({ id: c.id, libelle: nomCommune(c.nom) }))]}
          onChange={onChange}
          placeholder="Choisir la commune"
        />
      )}
    </View>
  );
}

const s = StyleSheet.create({
  lieu: { gap: 10 },
  titreLieu: { fontSize: 15, fontWeight: '600', color: couleurs.texte },
  declencheur: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  valeur: { flex: 1, fontSize: 16, color: couleurs.texte },
  voile: { flex: 1, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', padding: 16 },
  fenetre: { backgroundColor: couleurs.carte, borderRadius: rayons.grand, padding: 16, maxHeight: '80%', gap: 8 },
  titre: { fontSize: 17, fontWeight: '700', color: couleurs.texte, marginBottom: 4 },
  option: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 14, paddingHorizontal: 8, borderBottomWidth: 1, borderBottomColor: couleurs.fond },
  optionTexte: { fontSize: 16, color: couleurs.texte },
  optionChoisie: { color: couleurs.marque, fontWeight: '600' },
});
