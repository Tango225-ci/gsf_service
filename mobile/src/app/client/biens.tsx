import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, Alert, StyleSheet, Text, View } from 'react-native';
import { Badge, Bouton, Carte, Champ, ChoixLigne, Ecran, Groupe, Ligne, Note, Petit, Puce, Puces } from '@/components/ui';
import { ChampLieu } from '@/components/Selection';
import { api, messageErreur } from '@/lib/api';
import { useCatalogue } from '@/lib/catalogue';
import { LIBELLES_TITRE, useLecture, type Bien, type TitreBien } from '@/lib/demandes';
import { couleurs } from '@/lib/theme';

/** « Mes biens » : les terrains du client, enregistrés une fois, réutilisés par toutes ses demandes foncières. */
export default function MesBiens() {
  const { ajout: depuisDemande } = useLocalSearchParams<{ ajout?: string }>();
  const [ajout, setAjout] = useState(depuisDemande === '1');
  const [version, setVersion] = useState(0);
  const [edition, setEdition] = useState<string | null>(null);
  const { donnees: biens, erreur } = useLecture<Bien[]>(`/moi/biens?v=${version}`);

  const supprimer = (b: Bien) =>
    Alert.alert('Supprimer ce terrain ?', b.libelle, [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Supprimer',
        style: 'destructive',
        onPress: () =>
          api
            .delete(`/moi/biens/${b.id}`)
            .then(() => setVersion((v) => v + 1))
            .catch((e) => Alert.alert('Suppression impossible', messageErreur(e))),
      },
    ]);

  const enregistre = () => {
    // Ajouté depuis une demande : retour au formulaire, qui relit la liste
    if (depuisDemande === '1') return router.back();
    setAjout(false);
    setVersion((v) => v + 1);
  };

  return (
    <Ecran titre="Mes biens" retour>
      <Petit>Vos terrains en Côte d'Ivoire. Chaque demande foncière s'y rattache.</Petit>
      {!biens && !erreur && <ActivityIndicator color={couleurs.marque} />}
      {erreur && <Note texte={erreur} ton="retard" />}
      {biens?.map((b) =>
        edition === b.id ? (
          <FicheBien key={b.id} bien={b} onEnregistre={() => { setEdition(null); setVersion((v) => v + 1); }} onAnnule={() => setEdition(null)} />
        ) : (
        <Carte key={b.id}>
          <Ligne>
            <Text style={s.titre}>{b.libelle}</Text>
            {b.demandes > 0 && <Badge texte={`${b.demandes} demande${b.demandes > 1 ? 's' : ''}`} />}
          </Ligne>
          <Petit>
            {[b.zone?.nom, b.localite, b.lot && `lot ${b.lot}`, b.ilot && `îlot ${b.ilot}`, b.surface && `${b.surface} m²`].filter(Boolean).join(' · ') || 'Lieu non précisé'}
          </Petit>
          <Petit>Document : {LIBELLES_TITRE[b.titre]}</Petit>
          <Ligne>
            <Bouton titre="Visite de terrain" petit variante="secondaire" style={{ flex: 1 }} onPress={() => router.push('/client/nouvelle-demande?service=visite-terrain')} />
            <Bouton titre="Dossier ACD" petit variante="secondaire" style={{ flex: 1 }} onPress={() => router.push('/client/nouvelle-demande?service=dossier-acd')} />
          </Ligne>
          <Ligne>
            <Bouton titre="Modifier" petit variante="discret" icone="create-outline" onPress={() => setEdition(b.id)} />
            {b.demandes === 0 && <Bouton titre="Supprimer" petit variante="discret" icone="trash-outline" onPress={() => supprimer(b)} />}
          </Ligne>
        </Carte>
        ),
      )}

      {ajout ? <FicheBien onEnregistre={enregistre} onAnnule={() => setAjout(false)} /> : <Bouton titre="Ajouter un terrain" icone="add" onPress={() => setAjout(true)} />}
    </Ecran>
  );
}

/** Ajout d'un terrain, ou modification de `bien`. */
function FicheBien({ bien, onEnregistre, onAnnule }: { bien?: Bien; onEnregistre: () => void; onAnnule: () => void }) {
  const { catalogue } = useCatalogue();
  const [libelle, setLibelle] = useState(bien?.libelle ?? '');
  const [type, setType] = useState<'terrain' | 'construction'>(bien?.type ?? 'terrain');
  const [zone, setZone] = useState<string | null>(bien?.zone?.id ?? null);
  const [localite, setLocalite] = useState(bien?.localite ?? '');
  const [lot, setLot] = useState(bien?.lot ?? '');
  const [ilot, setIlot] = useState(bien?.ilot ?? '');
  const [surface, setSurface] = useState(bien?.surface ? String(bien.surface) : '');
  const [titre, setTitre] = useState<TitreBien | null>(bien?.titre ?? null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [envoi, setEnvoi] = useState(false);

  const enregistrer = async () => {
    setEnvoi(true);
    setErreur(null);
    try {
      const corps = {
        libelle,
        type,
        zone,
        localite: localite || null,
        lot: lot || null,
        ilot: ilot || null,
        surface: surface ? Number(surface.replace(/\D/g, '')) : null,
        titre,
      };
      if (bien) await api.patch(`/moi/biens/${bien.id}`, corps);
      else await api.post('/moi/biens', corps);
      onEnregistre();
    } catch (e) {
      setErreur(messageErreur(e));
    } finally {
      setEnvoi(false);
    }
  };

  return (
    <Carte>
      <Text style={s.titre}>{bien ? 'Modifier le terrain' : 'Nouveau terrain'}</Text>
      <Champ libelle="Nom" placeholder="Mon terrain de Bingerville" value={libelle} onChangeText={setLibelle} />
      <Groupe libelle="Type">
        <Puces>
          <Puce libelle="Terrain nu" actif={type === 'terrain'} onPress={() => setType('terrain')} />
          <Puce libelle="Construction" actif={type === 'construction'} onPress={() => setType('construction')} />
        </Puces>
      </Groupe>
      <ChampLieu libelle="Emplacement" valeur={zone} zones={catalogue?.zones ?? []} onChange={setZone} />
      <Champ libelle="Quartier ou village (facultatif)" placeholder="Akouai-Santai" value={localite} onChangeText={setLocalite} />
      <Ligne style={{ gap: 10 }}>
        <View style={{ flex: 1 }}>
          <Champ libelle="Lot" placeholder="112" value={lot} onChangeText={setLot} />
        </View>
        <View style={{ flex: 1 }}>
          <Champ libelle="Îlot" placeholder="8" value={ilot} onChangeText={setIlot} />
        </View>
      </Ligne>
      <Champ libelle="Surface en m² (facultatif)" placeholder="500" keyboardType="number-pad" value={surface} onChangeText={setSurface} />
      <Groupe libelle="Document du terrain">
        {(Object.keys(LIBELLES_TITRE) as TitreBien[]).map((t) => (
          <ChoixLigne key={t} libelle={LIBELLES_TITRE[t]} actif={titre === t} onPress={() => setTitre(t)} />
        ))}
      </Groupe>
      <Petit>Vous pourrez joindre les documents du terrain à votre agent.</Petit>
      {erreur && <Note texte={erreur} ton="retard" />}
      <Bouton titre="Enregistrer le terrain" chargement={envoi} onPress={() => void enregistrer()} />
      <Bouton titre="Annuler" variante="discret" onPress={onAnnule} />
    </Carte>
  );
}

const s = StyleSheet.create({
  titre: { fontSize: 16, fontWeight: '600', color: couleurs.texte, flex: 1 },
});
