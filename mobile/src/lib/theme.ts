/**
 * Couleurs de GSF : rouge, blanc et noir (logo « GSF · Géomètre Son Femme »).
 * Le rouge exact du logo est #F42409 ; pour les textes et boutons on prend un rouge
 * à peine plus foncé (#D91F07), lisible sur fond blanc (contraste 5:1).
 */
export const couleurs = {
  fond: '#F4F4F4',
  ecran: '#FAFAFA',
  carte: '#FFFFFF',
  texte: '#111111',
  discret: '#5E5E5E',
  bordure: '#E2E2E2',
  marque: '#D91F07',
  marqueLogo: '#F42409',
  marqueClair: '#FDECE9',
  surMarque: '#FFFFFF',
  // Noir : second ton de la marque (badges, éléments à traiter)
  accent: '#111111',
  accentClair: '#EBEBEB',
  ok: '#1E7A4F',
  okClair: '#E6F4EC',
  // Urgence des demandes pour l'équipe : une couleur par situation (lib/equipe.ts)
  urgRetard: '#B42318',
  urgRetardClair: '#FEE4E2',
  urgUrgente: '#C2410C',
  urgUrgenteClair: '#FFEDD5',
  urgProche: '#A16207',
  urgProcheClair: '#FEF3C7',
  urgNouvelle: '#1D4ED8',
  urgNouvelleClair: '#DBEAFE',
  attention: '#A15C07',
  // Retards en ambre foncé, pour ne pas se confondre avec le rouge de la marque
  retard: '#A15C07',
  retardClair: '#FDF1DE',
  gris: '#9A9A9A',
};

export const rayons = { petit: 8, moyen: 12, grand: 20 };
