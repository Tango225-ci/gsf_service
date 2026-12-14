import { router } from 'expo-router';
import { Linking, StyleSheet, Text, View } from 'react-native';
import { dateCourte, dateHeure } from '@/lib/demandes';
import type { Etape } from '@/lib/demo';
import { lienWhatsapp, type DemandeEquipe } from '@/lib/equipe';
import { couleurs } from '@/lib/theme';
import { FilSuivi } from './FilSuivi';
import { Avatar, Badge, Bouton, Carte, Petit } from './ui';

/** Client de la demande, avec ses moyens de contact, puis le proche sur place s'il y en a un. */
/** `conversation` : route du fil de messages de la demande, pour écrire au client dans l'app. */
export function CarteClient({ demande: d, conversation }: { demande: DemandeEquipe; conversation?: string }) {
  const c = d.client;
  const lieu = [c.ville, c.pays].filter(Boolean).join(', ');
  return (
    <Carte>
      <View style={s.ligne}>
        <Avatar nom={c.nom} />
        <View style={{ flex: 1 }}>
          <Text style={s.nom}>{c.nom}</Text>
          <Petit>{[lieu, c.telephone].filter(Boolean).join(' · ')}</Petit>
        </View>
      </View>
      <View style={s.boutons}>
        {conversation && <Bouton titre="Message" petit icone="chatbubble-outline" onPress={() => router.push(conversation as never)} />}
        {c.telephone && <Bouton titre="Appeler" petit variante="secondaire" icone="call-outline" onPress={() => void Linking.openURL(`tel:${c.telephone}`)} />}
        {(c.whatsapp || c.telephone) && (
          <Bouton titre="WhatsApp" petit variante="secondaire" icone="logo-whatsapp" onPress={() => void Linking.openURL(lienWhatsapp(c.whatsapp ?? c.telephone ?? ''))} />
        )}
        {c.email && <Bouton titre="Email" petit variante="discret" icone="mail-outline" onPress={() => void Linking.openURL(`mailto:${c.email}`)} />}
      </View>
      {d.proche && (
        <View style={s.proche}>
          <Petit>
            Sur place : {d.proche.nom}
            {d.proche.lien ? ` (${d.proche.lien})` : ''}
            {d.proche.ville ? ` · ${d.proche.ville}` : ''}
          </Petit>
          {d.proche.telephone && <Bouton titre={`Appeler ${d.proche.nom.split(' ')[0]}`} petit variante="discret" icone="call-outline" onPress={() => void Linking.openURL(`tel:${d.proche!.telephone}`)} />}
        </View>
      )}
    </Carte>
  );
}

/** Services demandés, avec les réponses du client au formulaire. */
export function ServicesDemande({ demande: d }: { demande: Pick<DemandeEquipe, 'services'> }) {
  return d.services.map((service) => (
    <Carte key={service.id}>
      <Text style={s.nom}>{service.nom}</Text>
      {service.formule && <Petit>Formule : {service.formule}</Petit>}
      {service.debut && <Petit>{service.fin ? `Du ${dateCourte(service.debut)} au ${dateCourte(service.fin)}` : `Le ${dateCourte(service.debut)}`}</Petit>}
      {service.terrain && <Petit>Terrain : {service.terrain.libelle}</Petit>}
      {service.reponses
        .filter((r) => !['Dates', 'Terrain'].includes(r.libelle))
        .map((r) => (
          <Petit key={r.libelle}>
            {r.libelle} : {r.valeur}
          </Petit>
        ))}
      {service.options.length > 0 && <Petit>Options : {service.options.join(', ')}</Petit>}
      {service.surDevis && <Badge texte="Prix à proposer" ton="accent" />}
    </Carte>
  ));
}

/** Tout le suivi de la demande ; ce que le client ne voit pas est marqué « interne ». */
export function SuiviEquipe({ demande: d }: { demande: DemandeEquipe }) {
  const etapes: Etape[] = (d.suivi ?? []).map((e) => ({
    titre: e.commentaire ?? 'Mise à jour',
    date: dateHeure(e.date),
    detail: e.visibleClient ? undefined : 'Interne : non visible par le client',
    etat: 'fait',
  }));
  if (etapes.length === 0) return <Petit>Aucun événement pour l'instant.</Petit>;
  return (
    <Carte>
      <FilSuivi etapes={etapes} />
    </Carte>
  );
}

const s = StyleSheet.create({
  ligne: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  nom: { fontSize: 16, fontWeight: '600', color: couleurs.texte },
  boutons: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  proche: { gap: 4, borderTopWidth: 1, borderTopColor: couleurs.bordure, paddingTop: 8 },
});
