import { useState } from 'react';
import { Alert, Linking, StyleSheet, Text } from 'react-native';
import { dateCourte } from '@/lib/demandes';
import { etatProposition, montantsProposition, type PropositionEquipe } from '@/lib/equipe';
import { fcfa } from '@/lib/format';
import { couleurs } from '@/lib/theme';
import { RangeePhotos } from './Photos';
import { Badge, Bouton, Carte, Ligne, LigneMontant, Petit } from './ui';

/**
 * Une proposition ou un devis, vu par l'équipe : détail, montants, coût partenaire et marge.
 * L'agent peut la retirer tant qu'elle est envoyée.
 */
export function CartePropositionEquipe({ proposition: p, unite, onRetirer }: { proposition: PropositionEquipe; unite: string | null; onRetirer?: () => Promise<void> }) {
  const [retrait, setRetrait] = useState(false);
  const etat = etatProposition(p);
  const inactive = ['withdrawn', 'declined', 'expired'].includes(p.statut) || etat.libelle === 'Expirée';
  const fraisOfficiels = p.lignes.filter((l) => l.type === 'frais_officiels').reduce((t, l) => t + l.montant, 0);
  const m = montantsProposition(p.total - fraisOfficiels, fraisOfficiels, p.fraisGsf, p.acompte);
  const marge = p.coutPartenaire !== null ? (p.prixUnitaire - p.coutPartenaire) * p.quantite : null;

  const retirer = () => {
    const confirmer = async () => {
      setRetrait(true);
      try {
        await onRetirer?.();
      } finally {
        setRetrait(false);
      }
    };

    Alert.alert('Retirer la proposition ?', `« ${p.libelle} » ne sera plus proposée au client.`, [
      { text: 'Annuler', style: 'cancel' },
      { text: 'Retirer', style: 'destructive', onPress: () => void confirmer() },
    ]);
  };

  return (
    <Carte style={inactive && { opacity: 0.6 }}>
      <Ligne>
        <Text style={s.titre}>{p.bien ? `${p.libelle} · ${p.bien.nom}` : p.libelle}</Text>
        <Badge texte={etat.libelle} ton={etat.ton} />
      </Ligne>
      {p.description && <Petit>{p.description}</Petit>}
      {(p.lieu || p.adresse) && <Petit>Lieu : {[p.lieu, p.adresse].filter(Boolean).join(' · ')}</Petit>}
      {p.carte && <Bouton titre="Voir sur la carte" petit variante="discret" icone="map-outline" onPress={() => void Linking.openURL(p.carte!)} />}
      <RangeePhotos photos={p.photos} taille={72} />

      {p.lignes.length > 0 ? (
        p.lignes.map((l, i) => <LigneMontant key={i} libelle={`${l.libelle}${l.type === 'frais_officiels' ? ' (frais officiels)' : ''}`} montant={fcfa(l.montant)} />)
      ) : (
        <LigneMontant libelle={`${fcfa(p.prixUnitaire)}${unite ? ` / ${unite}` : ''} × ${p.quantite}`} montant={fcfa(p.total)} />
      )}
      <LigneMontant libelle="Frais de service GSF" montant={fcfa(p.fraisGsf)} />
      <LigneMontant libelle="Total pour le client" montant={fcfa(m.total)} total fort />
      <LigneMontant libelle={`À la commande (acompte ${p.acompte} % + frais)`} montant={fcfa(m.aLaCommande)} discret />
      {m.solde > 0 && <LigneMontant libelle="Solde" montant={fcfa(m.solde)} discret />}

      {marge !== null && (
        <Petit style={s.interne}>
          Interne : partenaire {fcfa(p.coutPartenaire!)}
          {unite ? ` / ${unite}` : ''} · marge {fcfa(marge)} + frais GSF
        </Petit>
      )}
      {p.valableJusquau && <Petit>Valable jusqu'au {dateCourte(p.valableJusquau)}</Petit>}
      {p.statut === 'sent' && onRetirer && <Bouton titre="Retirer" petit variante="discret" icone="close-circle-outline" chargement={retrait} onPress={retirer} />}
    </Carte>
  );
}

const s = StyleSheet.create({
  titre: { fontSize: 15, fontWeight: '600', color: couleurs.texte, flex: 1 },
  interne: { color: couleurs.attention },
});
