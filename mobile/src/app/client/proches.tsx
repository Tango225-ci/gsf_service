import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { StyleSheet, Text } from 'react-native';
import { Bouton, Carte, Champ, Chargement, Ecran, Ligne, Note, Petit } from '@/components/ui';
import { api, messageErreur } from '@/lib/api';
import { couleurs } from '@/lib/theme';
import type { Proche } from '@/lib/types';

type Formulaire = { nom_complet: string; telephone: string; relation: string; ville: string };
const VIDE: Formulaire = { nom_complet: '', telephone: '', relation: '', ville: '' };

/**
 * « Mes proches sur place » : les personnes de confiance du client en Côte d'Ivoire
 * (elles reçoivent un document, accueillent un agent…).
 */
export default function MesProches() {
  const [proches, setProches] = useState<Proche[] | null>(null);
  /** Proche en cours de modification (id), « nouveau » pour un ajout, null sinon. */
  const [edition, setEdition] = useState<string | null>(null);
  const [form, setForm] = useState<Formulaire>(VIDE);
  const [envoi, setEnvoi] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);

  const charger = useCallback(() => {
    api
      .get<Proche[]>('/moi/proches')
      .then(setProches)
      .catch((e) => setErreur(messageErreur(e)));
  }, []);

  useFocusEffect(charger);

  const ouvrir = (proche?: Proche) => {
    setErreur(null);
    setEdition(proche?.id ?? 'nouveau');
    setForm(
      proche
        ? { nom_complet: proche.nom_complet, telephone: proche.telephone ?? '', relation: proche.relation ?? '', ville: proche.ville ?? '' }
        : VIDE,
    );
  };

  const enregistrer = async () => {
    setEnvoi(true);
    setErreur(null);
    const corps = {
      nom_complet: form.nom_complet.trim(),
      telephone: form.telephone.trim() || null,
      relation: form.relation.trim() || null,
      ville: form.ville.trim() || null,
    };
    try {
      if (edition === 'nouveau') await api.post('/moi/proches', corps);
      else await api.patch(`/moi/proches/${edition}`, corps);
      setEdition(null);
      charger();
    } catch (e) {
      setErreur(messageErreur(e));
    } finally {
      setEnvoi(false);
    }
  };

  const supprimer = async (id: string) => {
    setErreur(null);
    try {
      await api.delete(`/moi/proches/${id}`);
      setEdition(null);
      charger();
    } catch (e) {
      setErreur(messageErreur(e));
    }
  };

  const champ = (cle: keyof Formulaire) => ({ value: form[cle], onChangeText: (t: string) => setForm({ ...form, [cle]: t }) });

  if (proches === null && !erreur) return <Chargement />;

  return (
    <Ecran titre="Mes proches sur place" retour>
      <Petit>Une personne de confiance en Côte d'Ivoire peut recevoir un document ou accueillir votre agent à votre place.</Petit>
      {erreur && <Note texte={erreur} ton="retard" />}

      {proches?.map((p) =>
        edition === p.id ? null : (
          <Carte key={p.id} onPress={() => ouvrir(p)}>
            <Text style={s.nom}>{p.nom_complet}</Text>
            <Petit>{[p.relation, p.ville, p.telephone].filter(Boolean).join(' · ') || 'Touchez pour compléter'}</Petit>
          </Carte>
        ),
      )}
      {proches?.length === 0 && edition === null && <Petit>Aucun proche enregistré pour le moment.</Petit>}

      {edition ? (
        <Carte style={{ gap: 12 }}>
          <Text style={s.nom}>{edition === 'nouveau' ? 'Nouveau proche' : 'Modifier le proche'}</Text>
          <Champ libelle="Nom complet" placeholder="Fatou Koné" {...champ('nom_complet')} />
          <Champ libelle="Lien" placeholder="Sœur, oncle, ami…" {...champ('relation')} />
          <Champ libelle="Téléphone" placeholder="+225 07 00 00 00 00" keyboardType="phone-pad" {...champ('telephone')} />
          <Champ libelle="Ville" placeholder="Abidjan" {...champ('ville')} />
          <Bouton titre="Enregistrer" icone="checkmark" desactive={!form.nom_complet.trim()} chargement={envoi} onPress={() => void enregistrer()} />
          <Ligne>
            <Bouton titre="Annuler" variante="discret" petit style={{ flex: 1 }} onPress={() => setEdition(null)} />
            {edition !== 'nouveau' && (
              <Bouton titre="Supprimer" variante="discret" petit icone="trash-outline" style={{ flex: 1 }} onPress={() => void supprimer(edition)} />
            )}
          </Ligne>
        </Carte>
      ) : (
        <Bouton titre="Ajouter un proche" variante="secondaire" icone="add" onPress={() => ouvrir()} />
      )}
    </Ecran>
  );
}

const s = StyleSheet.create({
  nom: { fontSize: 16, fontWeight: '600', color: couleurs.texte },
});
