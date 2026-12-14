import { Ionicons } from '@expo/vector-icons';
import { router } from 'expo-router';
import { useRef, useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View, type ScrollViewInstance } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { api, messageErreur } from '@/lib/api';
import { heureMessage, useLectureReguliere, type Conversation, type Fil } from '@/lib/messages';
import { couleurs, rayons } from '@/lib/theme';
import { Avatar, Carte, Ecran, Note, Petit } from './ui';

/** Liste des fils de discussion, un par demande. `base` : préfixe des routes du rôle (/client, /agent…). */
export function ListeConversations({ base }: { base: string }) {
  const { donnees: fils, erreur } = useLectureReguliere<Conversation[]>('/conversations', 30_000);

  return (
    <Ecran titre="Messages">
      {erreur && <Note texte={erreur} ton="retard" />}
      {!fils && !erreur && <ActivityIndicator color={couleurs.marque} />}
      {fils && fils.length === 0 && <Petit>Aucune conversation pour l'instant. Un fil s'ouvre pour chaque demande en cours.</Petit>}
      {fils?.map((c) => (
        <Carte key={c.id} onPress={() => router.push(`${base}/conversation/${c.id}` as never)}>
          <View style={s.ligneConv}>
            <Avatar nom={c.avec} />
            <View style={{ flex: 1, gap: 2 }}>
              <View style={s.rangee}>
                <Text style={s.nom} numberOfLines={1}>
                  {c.avec}
                </Text>
                <Text style={s.heure}>{heureMessage(c.dernier?.le ?? null)}</Text>
              </View>
              <Text style={s.sujet} numberOfLines={1}>
                {c.titre ? `${c.titre} · ` : ''}
                {c.numero}
              </Text>
              <Text style={[s.apercu, c.nonLus > 0 && s.apercuNonLu]} numberOfLines={1}>
                {c.dernier ? `${c.dernier.deMoi ? 'Vous : ' : ''}${c.dernier.texte ?? ''}` : 'Aucun message. Écrivez le premier.'}
              </Text>
            </View>
            {c.nonLus > 0 && (
              <View style={s.pastille}>
                <Text style={s.pastilleTexte}>{c.nonLus}</Text>
              </View>
            )}
          </View>
        </Carte>
      ))}
    </Ecran>
  );
}

/** Un fil de discussion (maquette client 10) : relu toutes les 8 secondes tant qu'il est affiché. */
export function EcranConversation({ id, texteInitial }: { id: string; texteInitial?: string }) {
  const { donnees: fil, erreur, remplacer } = useLectureReguliere<Fil>(`/conversations/${id}`, 8_000);
  const [texte, setTexte] = useState(texteInitial ?? '');
  const [envoi, setEnvoi] = useState(false);
  const [echec, setEchec] = useState<string | null>(null);
  const defilement = useRef<ScrollViewInstance>(null);

  const envoyer = async () => {
    if (!texte.trim() || envoi) return;
    setEnvoi(true);
    setEchec(null);
    try {
      remplacer(await api.post<Fil>(`/conversations/${id}`, { texte: texte.trim() }));
      setTexte('');
    } catch (e) {
      setEchec(messageErreur(e));
    } finally {
      setEnvoi(false);
    }
  };

  return (
    <SafeAreaView style={s.ecran} edges={['top', 'bottom']}>
      <View style={s.entete}>
        <Pressable accessibilityRole="button" accessibilityLabel="Retour" hitSlop={10} onPress={() => router.back()} style={s.retour}>
          <Ionicons name="chevron-back" size={24} color={couleurs.texte} />
        </Pressable>
        {fil && <Avatar nom={fil.avec} taille={34} />}
        <View style={{ flex: 1 }}>
          <Text style={s.nom} numberOfLines={1}>
            {fil?.avec ?? 'Conversation'}
          </Text>
          {fil && (
            <Text style={s.heure} numberOfLines={1}>
              {fil.demande.titre ? `${fil.demande.titre} · ` : ''}
              {fil.demande.numero}
            </Text>
          )}
        </View>
      </View>
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView ref={defilement} contentContainerStyle={s.fil} onContentSizeChange={() => defilement.current?.scrollToEnd({ animated: false })}>
          {erreur && <Note texte={erreur} ton="retard" />}
          {!fil && !erreur && <ActivityIndicator color={couleurs.marque} />}
          {fil && fil.messages.length === 0 && <Petit style={{ textAlign: 'center' }}>Aucun message pour l'instant. Écrivez le premier.</Petit>}
          {fil?.messages.map((m) => (
            <View key={m.id} style={[s.bulle, m.deMoi ? s.bulleMoi : s.bulleAutre]}>
              {!m.deMoi && m.auteur && m.auteur !== fil.avec && <Text style={s.auteur}>{m.auteur}</Text>}
              <Text style={[s.bulleTexte, m.deMoi && { color: couleurs.surMarque }]}>{m.texte}</Text>
              <Text style={[s.bulleHeure, m.deMoi && { color: couleurs.marqueClair }]}>
                {heureMessage(m.le)}
                {m.deMoi && m.lu ? ' · Lu' : ''}
              </Text>
            </View>
          ))}
        </ScrollView>
        {echec && <Text style={s.echec}>{echec}</Text>}
        <View style={s.saisie}>
          <TextInput value={texte} onChangeText={setTexte} placeholder="Écrire un message…" placeholderTextColor={couleurs.gris} style={s.champ} multiline maxLength={2000} />
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Envoyer"
            accessibilityState={{ disabled: !texte.trim() || envoi }}
            onPress={() => void envoyer()}
            style={[s.envoyer, (!texte.trim() || envoi) && { opacity: 0.5 }]}
          >
            {envoi ? <ActivityIndicator color={couleurs.surMarque} /> : <Ionicons name="send" size={20} color={couleurs.surMarque} />}
          </Pressable>
        </View>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const s = StyleSheet.create({
  ecran: { flex: 1, backgroundColor: couleurs.ecran },
  entete: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 8, paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: couleurs.bordure, backgroundColor: couleurs.carte },
  retour: { width: 40, height: 40, alignItems: 'center', justifyContent: 'center' },
  ligneConv: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  rangee: { flexDirection: 'row', justifyContent: 'space-between', gap: 8 },
  nom: { fontSize: 16, fontWeight: '600', color: couleurs.texte, flexShrink: 1 },
  heure: { fontSize: 12, color: couleurs.discret },
  sujet: { fontSize: 13, color: couleurs.marque, fontWeight: '500' },
  apercu: { fontSize: 14, color: couleurs.discret },
  apercuNonLu: { color: couleurs.texte, fontWeight: '600' },
  pastille: { minWidth: 22, height: 22, borderRadius: 11, backgroundColor: couleurs.marque, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 6 },
  pastilleTexte: { color: couleurs.surMarque, fontSize: 12, fontWeight: '700' },
  fil: { padding: 16, gap: 10, flexGrow: 1, justifyContent: 'flex-end' },
  bulle: { maxWidth: '82%', borderRadius: rayons.grand, paddingHorizontal: 14, paddingVertical: 10, gap: 4 },
  bulleAutre: { alignSelf: 'flex-start', backgroundColor: couleurs.carte, borderWidth: 1, borderColor: couleurs.bordure, borderBottomLeftRadius: 6 },
  bulleMoi: { alignSelf: 'flex-end', backgroundColor: couleurs.marque, borderBottomRightRadius: 6 },
  auteur: { fontSize: 12, fontWeight: '600', color: couleurs.marque },
  bulleTexte: { fontSize: 15, color: couleurs.texte, lineHeight: 21 },
  bulleHeure: { fontSize: 11, color: couleurs.discret, alignSelf: 'flex-end' },
  echec: { color: couleurs.urgRetard, fontSize: 13, paddingHorizontal: 16, paddingBottom: 4 },
  saisie: { flexDirection: 'row', alignItems: 'flex-end', gap: 8, padding: 10, borderTopWidth: 1, borderTopColor: couleurs.bordure, backgroundColor: couleurs.carte },
  champ: { flex: 1, minHeight: 44, maxHeight: 120, borderRadius: 22, borderWidth: 1, borderColor: couleurs.bordure, paddingHorizontal: 16, paddingTop: 11, fontSize: 15, color: couleurs.texte },
  envoyer: { width: 44, height: 44, borderRadius: 22, backgroundColor: couleurs.marque, alignItems: 'center', justifyContent: 'center' },
});
