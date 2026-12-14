import { router } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, StyleSheet, Text } from 'react-native';
import { Cloche } from '@/components/Cloche';
import { Badge, Carte, Ecran, Ligne, Note, Petit, Puce, Puces } from '@/components/ui';
import { dateHeure, useLecture } from '@/lib/demandes';
import { resumeEquipe, urgence, URGENCES, type DemandeEquipe } from '@/lib/equipe';
import { couleurs } from '@/lib/theme';

const CATEGORIES = [
  { slug: 'sejour', nom: 'Séjour' },
  { slug: 'demarches', nom: 'Démarches' },
  { slug: 'foncier', nom: 'Foncier' },
  { slug: 'autre', nom: 'Autre' },
];

/**
 * Maquette coordinateur 1 : les demandes reçues, les plus urgentes en haut.
 * « À affecter » : sans agent ; « Affectées » : en cours, pour réaffecter au besoin.
 */
export default function DemandesAAffecter() {
  const { donnees, erreur } = useLecture<DemandeEquipe[]>('/equipe/demandes');
  const [vue, setVue] = useState<'aAffecter' | 'affectees'>('aAffecter');
  const [categorie, setCategorie] = useState<string | null>(null);

  const demandes = donnees ?? [];
  const aAffecter = demandes.filter((d) => !d.agent);
  const affectees = demandes.filter((d) => d.agent);
  const retards = demandes.filter((d) => urgence(d).urgence === 'retard').length;
  const liste = (vue === 'aAffecter' ? aAffecter : affectees).filter((d) => !categorie || d.services.some((s) => s.categorie === categorie));

  return (
    <Ecran
      titre="Demandes"
      actionDroite={<Cloche base="/coordinateur" />}
      sousTitre={donnees ? `${aAffecter.length} à affecter · ${affectees.length} affectées${retards ? ` · ${retards} en retard` : ''}` : undefined}
    >
      <Puces>
        <Puce libelle={`À affecter · ${aAffecter.length}`} actif={vue === 'aAffecter'} onPress={() => setVue('aAffecter')} />
        <Puce libelle={`Affectées · ${affectees.length}`} actif={vue === 'affectees'} onPress={() => setVue('affectees')} />
      </Puces>
      <Puces>
        <Puce libelle="Tout" actif={!categorie} onPress={() => setCategorie(null)} />
        {CATEGORIES.map((c) => (
          <Puce key={c.slug} libelle={c.nom} actif={categorie === c.slug} onPress={() => setCategorie(c.slug)} />
        ))}
      </Puces>

      {erreur && <Note texte={erreur} ton="retard" />}
      {!donnees && !erreur && <ActivityIndicator color={couleurs.marque} />}
      {donnees && liste.length === 0 && <Petit>{vue === 'aAffecter' ? 'Aucune demande à affecter. Tout est pris en charge.' : 'Aucune demande affectée en cours.'}</Petit>}

      {liste.map((d) => {
        const u = urgence(d);
        // Affectée : en vert ; un retard ou une échéance proche reste signalé sous le titre
        const alerte = d.agent && ['retard', 'urgente', 'proche'].includes(u.urgence);
        return (
          <Carte key={d.id} bande={d.agent ? couleurs.ok : URGENCES[u.urgence].couleur} onPress={() => router.push(`/coordinateur/affecter/${d.id}`)}>
            <Ligne>
              <Text style={s.titre}>{d.titre}</Text>
              {d.agent ? <Badge texte="Affectée" ton="ok" /> : <Badge texte={u.badge} ton={URGENCES[u.urgence].ton} />}
            </Ligne>
            {alerte && <Petit style={{ color: URGENCES[u.urgence].couleur, fontWeight: '600' }}>{u.badge}</Petit>}
            <Petit>{resumeEquipe(d)}</Petit>
            <Ligne>
              <Petit style={s.numero}>{d.numero}</Petit>
              {d.envoyeeLe && <Petit>Reçue le {dateHeure(d.envoyeeLe)}</Petit>}
            </Ligne>
            {d.agent && <Petit style={{ color: couleurs.ok, fontWeight: '600' }}>Agent : {d.agent.nom}</Petit>}
          </Carte>
        );
      })}
    </Ecran>
  );
}

const s = StyleSheet.create({
  titre: { fontSize: 16, fontWeight: '600', color: couleurs.texte, flex: 1 },
  numero: { fontFamily: 'monospace', fontSize: 12 },
});
