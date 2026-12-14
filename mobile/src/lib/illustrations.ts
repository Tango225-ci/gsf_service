/**
 * Illustrations des rubriques (assets/images/rubriques, dessins vectoriels aux couleurs de GSF).
 * Un service sans illustration propre prend celle de sa catégorie.
 */
const IMAGES: Record<string, number> = {
  'residence-meublee': require('../../assets/images/rubriques/residence.svg'),
  'location-vehicule': require('../../assets/images/rubriques/vehicule.svg'),
  'accueil-aeroport': require('../../assets/images/rubriques/aeroport.svg'),
  sejour: require('../../assets/images/rubriques/residence.svg'),
  demarches: require('../../assets/images/rubriques/demarches.svg'),
  foncier: require('../../assets/images/rubriques/foncier.svg'),
  autre: require('../../assets/images/rubriques/autre.svg'),
};

export function illustration(slug: string, categorie?: string): number | undefined {
  return IMAGES[slug] ?? (categorie ? IMAGES[categorie] : undefined);
}
