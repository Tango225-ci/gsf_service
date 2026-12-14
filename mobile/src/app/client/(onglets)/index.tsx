import { Ionicons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import { router } from 'expo-router';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { CarteDemande } from '@/components/CarteDemande';
import { Cloche } from '@/components/Cloche';
import { Bouton, Ecran, Note, Petit, TitreSection } from '@/components/ui';
import { ICONES, prixAffiche, prixCategorie, useCatalogue } from '@/lib/catalogue';
import { estTerminee, tonDemande, useLecture, type Demande } from '@/lib/demandes';
import { illustration } from '@/lib/illustrations';
import { useSession } from '@/lib/session';
import { couleurs, rayons } from '@/lib/theme';

/**
 * Maquette client 1 : demande qui attend le client en haut, le catalogue avec un prix indicatif,
 * puis les demandes en cours. Tout vient de l'API.
 */
export default function AccueilClient() {
  const { utilisateur } = useSession();
  const { catalogue, chargement, erreur, recharger } = useCatalogue();
  const { donnees: demandes } = useLecture<Demande[]>('/demandes');
  const enCours = (demandes ?? []).filter((d) => !estTerminee(d));
  const aTraiter = enCours.find((d) => tonDemande(d) === 'accent');

  return (
    <Ecran titre={`Bonjour ${utilisateur?.prenom ?? ''}`} actionDroite={<Cloche />}>
      {aTraiter && <CarteDemande demande={aTraiter} numero={false} />}

      <TitreSection titre="Nos services" />
      {erreur && (
        <>
          <Note texte={erreur} ton="retard" />
          <Bouton titre="Réessayer" variante="secondaire" petit onPress={() => void recharger()} />
        </>
      )}
      {chargement && <ActivityIndicator color={couleurs.marque} />}
      {catalogue && (
        <View style={s.grille}>
          {/* Le séjour est mis en avant service par service, les autres catégories en une tuile */}
          {catalogue.categories.flatMap((c) =>
            c.slug === 'sejour'
              ? c.services.map((service) => (
                  <Tuile
                    key={service.slug}
                    titre={service.nom}
                    prix={prixAffiche(service)}
                    icone={ICONES[service.slug] ?? ICONES.sejour}
                    image={illustration(service.slug, c.slug)}
                    onPress={() => router.push(`/client/service/${service.slug}`)}
                  />
                ))
              : [
                  <Tuile
                    key={c.slug}
                    titre={c.nom}
                    prix={prixCategorie(c)}
                    icone={ICONES[c.slug] ?? 'grid-outline'}
                    image={illustration(c.slug)}
                    onPress={() =>
                      router.push(c.services.length === 1 ? `/client/service/${c.services[0].slug}` : `/client/categorie/${c.slug}`)
                    }
                  />,
                ],
          )}
        </View>
      )}

      <TitreSection titre="Mes demandes" action={<Bouton titre="Tout voir" variante="discret" petit onPress={() => router.navigate('/client/demandes')} />} />
      {demandes && enCours.length === 0 && <Petit>Aucune demande en cours. Choisissez un service ci-dessus.</Petit>}
      {enCours
        .filter((d) => d !== aTraiter)
        .slice(0, 3)
        .map((d) => (
          <CarteDemande key={d.id} demande={d} numero={false} />
        ))}
    </Ecran>
  );
}

function Tuile({ titre, prix, image, icone, onPress }: { titre: string; prix: string; image?: number; icone: React.ComponentProps<typeof Ionicons>['name']; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={titre} onPress={onPress} style={({ pressed }) => [s.tuile, pressed && { opacity: 0.85 }]}>
      {image ? <Image source={image} style={s.tuileImage} contentFit="cover" /> : <View style={[s.tuileImage, s.tuileSansImage]}><Ionicons name={icone} size={28} color={couleurs.marque} /></View>}
      <View style={s.tuileTexte}>
        <Text style={s.tuileTitre} numberOfLines={2}>{titre}</Text>
        <Text style={s.tuilePrix}>{prix}</Text>
      </View>
    </Pressable>
  );
}

const s = StyleSheet.create({
  grille: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  tuile: { width: '48%', flexGrow: 1, borderRadius: rayons.moyen, backgroundColor: couleurs.carte, borderWidth: 1, borderColor: couleurs.bordure, overflow: 'hidden' },
  tuileImage: { width: '100%', aspectRatio: 16 / 9, backgroundColor: couleurs.marqueClair },
  tuileSansImage: { alignItems: 'center', justifyContent: 'center' },
  tuileTexte: { padding: 10, gap: 2 },
  tuileTitre: { fontSize: 14, fontWeight: '600', color: couleurs.texte },
  tuilePrix: { fontSize: 12, color: couleurs.discret },
});
