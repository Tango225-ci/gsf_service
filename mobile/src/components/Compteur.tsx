import { Ionicons } from '@expo/vector-icons';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { couleurs, rayons } from '@/lib/theme';
import { styles as ui } from './ui';

export type Personnes = { adultes: number; enfants: number };

/** Nombre de personnes : adultes (au moins 1) et enfants, avec des boutons − et +. */
export function ChampPersonnes({ libelle, valeur, onChange }: { libelle: string; valeur: Personnes; onChange: (v: Personnes) => void }) {
  return (
    <View style={ui.groupe}>
      <Text style={ui.libelle}>{libelle}</Text>
      <View style={s.carte}>
        <Compteur libelle="Adultes" valeur={valeur.adultes} min={1} onChange={(adultes) => onChange({ ...valeur, adultes })} />
        <View style={s.separateur} />
        <Compteur libelle="Enfants" valeur={valeur.enfants} min={0} onChange={(enfants) => onChange({ ...valeur, enfants })} />
      </View>
    </View>
  );
}

function Compteur({ libelle, detail, valeur, min, onChange }: { libelle: string; detail?: string; valeur: number; min: number; onChange: (v: number) => void }) {
  return (
    <View style={s.ligne}>
      <View style={{ flex: 1 }}>
        <Text style={s.libelle}>{libelle}</Text>
        {detail && <Text style={s.detail}>{detail}</Text>}
      </View>
      <Bouton icone="remove" libelle={`Moins de ${libelle.toLowerCase()}`} desactive={valeur <= min} onPress={() => onChange(valeur - 1)} />
      <Text style={s.valeur}>{valeur}</Text>
      <Bouton icone="add" libelle={`Plus de ${libelle.toLowerCase()}`} desactive={valeur >= 50} onPress={() => onChange(valeur + 1)} />
    </View>
  );
}

function Bouton({ icone, libelle, desactive, onPress }: { icone: 'add' | 'remove'; libelle: string; desactive: boolean; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={libelle} disabled={desactive} hitSlop={6} onPress={onPress} style={[s.bouton, desactive && s.boutonInactif]}>
      <Ionicons name={icone} size={20} color={desactive ? couleurs.bordure : couleurs.marque} />
    </Pressable>
  );
}

const s = StyleSheet.create({
  carte: { borderRadius: rayons.moyen, borderWidth: 1, borderColor: couleurs.bordure, backgroundColor: couleurs.carte, paddingHorizontal: 14 },
  separateur: { height: 1, backgroundColor: couleurs.fond },
  ligne: { flexDirection: 'row', alignItems: 'center', gap: 14, paddingVertical: 12 },
  libelle: { fontSize: 16, color: couleurs.texte },
  detail: { fontSize: 12, color: couleurs.discret },
  valeur: { fontSize: 17, fontWeight: '600', color: couleurs.texte, minWidth: 22, textAlign: 'center' },
  bouton: { width: 36, height: 36, borderRadius: 18, borderWidth: 1, borderColor: couleurs.marque, alignItems: 'center', justifyContent: 'center' },
  boutonInactif: { borderColor: couleurs.bordure },
});
