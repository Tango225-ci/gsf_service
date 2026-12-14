import { router } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator } from 'react-native';
import { CarteDemande } from '@/components/CarteDemande';
import { Cloche } from '@/components/Cloche';
import { Bouton, Ecran, Note, Petit, Puce, Puces } from '@/components/ui';
import { estTerminee, useLecture, type Demande } from '@/lib/demandes';
import { couleurs } from '@/lib/theme';

/** Liste des demandes du client, en cours ou terminées. */
export default function DemandesClient() {
  const [filtre, setFiltre] = useState<'encours' | 'terminees'>('encours');
  const { donnees, erreur, chargement } = useLecture<Demande[]>('/demandes');
  const liste = (donnees ?? []).filter((d) => (filtre === 'terminees') === estTerminee(d));

  return (
    <Ecran titre="Mes demandes" actionDroite={<Cloche />}>
      <Puces>
        <Puce libelle="En cours" actif={filtre === 'encours'} onPress={() => setFiltre('encours')} />
        <Puce libelle="Terminées" actif={filtre === 'terminees'} onPress={() => setFiltre('terminees')} />
      </Puces>
      {chargement && <ActivityIndicator color={couleurs.marque} />}
      {erreur && <Note texte={erreur} ton="retard" />}
      {donnees && liste.length === 0 && <Petit>{filtre === 'encours' ? 'Aucune demande en cours.' : 'Aucune demande terminée.'}</Petit>}
      {liste.map((d) => (
        <CarteDemande key={d.id} demande={d} />
      ))}
      <Bouton titre="Nouvelle demande" icone="add" variante="secondaire" onPress={() => router.push('/client')} />
    </Ecran>
  );
}
