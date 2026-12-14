import { Image } from 'expo-image';
import { router, useLocalSearchParams } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';
import { Bouton, Carte, Chargement, Ecran, Note, Petit } from '@/components/ui';
import { prixAffiche, useCatalogue } from '@/lib/catalogue';
import { illustration } from '@/lib/illustrations';
import { couleurs, rayons } from '@/lib/theme';

/** Maquette client 8 (catégorie Foncier), valable pour chaque catégorie : ses services et leur prix. */
export default function CategorieServices() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { categorie: trouver, chargement, erreur, recharger } = useCatalogue();
  const categorie = trouver(id ?? '');

  if (chargement) return <Chargement />;
  if (!categorie) {
    return (
      <Ecran titre="Catégorie" retour>
        <Note texte={erreur ?? "Cette catégorie n'existe pas."} ton="retard" />
        {erreur && <Bouton titre="Réessayer" variante="secondaire" petit onPress={() => void recharger()} />}
      </Ecran>
    );
  }

  return (
    <Ecran titre={categorie.nom} retour>
      {illustration(categorie.slug) && <Image source={illustration(categorie.slug)} style={s.image} contentFit="cover" />}
      {id === 'foncier' && <Petit>Pour votre terrain en Côte d'Ivoire, même à distance. Tout est géré par le cabinet de géomètres de GSF.</Petit>}
      {categorie.services.map((service) => (
        <Carte key={service.slug} onPress={() => router.push(`/client/service/${service.slug}`)}>
          <View style={s.rangee}>
            <Text style={s.nom}>{service.nom}</Text>
            <Text style={s.prix}>{prixAffiche(service)}</Text>
          </View>
          {service.description && <Petit>{service.description}</Petit>}
        </Carte>
      ))}
      {id === 'foncier' && (
        <Carte onPress={() => router.push('/client/biens')}>
          <Text style={s.nom}>Mes biens</Text>
          <Petit>Enregistrez vos terrains une fois : chaque demande foncière s'y rattache.</Petit>
        </Carte>
      )}
    </Ecran>
  );
}

const s = StyleSheet.create({
  image: { width: '100%', aspectRatio: 16 / 9, borderRadius: rayons.moyen },
  rangee: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline', gap: 8 },
  nom: { fontSize: 16, fontWeight: '600', color: couleurs.texte, flex: 1 },
  prix: { fontSize: 14, fontWeight: '600', color: couleurs.marque },
});
