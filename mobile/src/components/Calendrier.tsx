import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { couleurs, rayons } from '@/lib/theme';
import { Bouton, styles as ui } from './ui';

/**
 * Choix d'une date (avec l'heure si besoin) ou d'une période dans un calendrier.
 * Les dates sont au format ISO : « 2026-12-24 », « 2026-12-24T20:30 ».
 */

const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const JOURS = ['L', 'M', 'M', 'J', 'V', 'S', 'D'];
const HEURES = Array.from({ length: 24 }, (_, h) => String(h).padStart(2, '0'));
const MINUTES = ['00', '15', '30', '45'];

const iso = (a: number, m: number, j: number) => `${a}-${String(m + 1).padStart(2, '0')}-${String(j).padStart(2, '0')}`;

function aujourdhui(): string {
  const d = new Date();
  return iso(d.getFullYear(), d.getMonth(), d.getDate());
}

/** « 2026-12-24 » → « mer. 24 déc. 2026 », avec l'heure si elle est donnée. */
export function dateLisible(valeur: string): string {
  const [a, m, j] = valeur.slice(0, 10).split('-').map(Number);
  const jour = new Date(a, m - 1, j).toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
  return valeur.length > 10 ? `${jour} à ${valeur.slice(11, 16).replace(':', ' h ')}` : jour;
}

/** Zone cliquable qui ressemble à un champ et ouvre le calendrier. */
function Declencheur({ libelle, texte, onPress }: { libelle: string; texte: string | null; onPress: () => void }) {
  return (
    <View style={ui.groupe}>
      <Text style={ui.libelle}>{libelle}</Text>
      <Pressable accessibilityRole="button" accessibilityLabel={libelle} onPress={onPress} style={[ui.champ, s.declencheur]}>
        <Ionicons name="calendar-outline" size={18} color={couleurs.marque} />
        <Text style={[s.valeur, !texte && { color: couleurs.gris }]} numberOfLines={1}>
          {texte ?? 'Choisir dans le calendrier'}
        </Text>
      </Pressable>
    </View>
  );
}

/** Une date, avec l'heure si `avecHeure`. */
export function ChampDate({ libelle, valeur, avecHeure = false, onChange }: { libelle: string; valeur: string; avecHeure?: boolean; onChange: (v: string) => void }) {
  const [ouvert, setOuvert] = useState(false);
  return (
    <>
      <Declencheur libelle={libelle} texte={valeur ? dateLisible(valeur) : null} onPress={() => setOuvert(true)} />
      {ouvert && (
        <Fenetre
          mode="date"
          avecHeure={avecHeure}
          debut={valeur.slice(0, 10)}
          heure={valeur.length > 10 ? valeur.slice(11, 16) : '12:00'}
          onFermer={() => setOuvert(false)}
          onValider={(d, _f, h) => {
            onChange(avecHeure ? `${d}T${h}` : d);
            setOuvert(false);
          }}
        />
      )}
    </>
  );
}

/** Une période : date de début et date de fin choisies dans le même calendrier. */
export function ChampPeriode({
  libelle,
  valeur,
  onChange,
  resume,
}: {
  libelle: string;
  valeur: { debut: string; fin: string };
  onChange: (v: { debut: string; fin: string }) => void;
  /** Texte sous le champ, ex. « 7 nuits ». */
  resume?: string | null;
}) {
  const [ouvert, setOuvert] = useState(false);
  const texte = valeur.debut && valeur.fin ? `${dateLisible(valeur.debut)} → ${dateLisible(valeur.fin)}` : null;
  return (
    <>
      <Declencheur libelle={libelle} texte={texte} onPress={() => setOuvert(true)} />
      {resume ? <Text style={s.resume}>{resume}</Text> : null}
      {ouvert && (
        <Fenetre
          mode="periode"
          debut={valeur.debut}
          fin={valeur.fin}
          onFermer={() => setOuvert(false)}
          onValider={(debut, fin) => {
            onChange({ debut, fin });
            setOuvert(false);
          }}
        />
      )}
    </>
  );
}

function Fenetre({
  mode,
  avecHeure = false,
  debut: debutInitial,
  fin: finInitiale = '',
  heure: heureInitiale = '12:00',
  onFermer,
  onValider,
}: {
  mode: 'date' | 'periode';
  avecHeure?: boolean;
  debut: string;
  fin?: string;
  heure?: string;
  onFermer: () => void;
  onValider: (debut: string, fin: string, heure: string) => void;
}) {
  const min = aujourdhui();
  const depart = new Date(`${debutInitial || min}T12:00`);
  const [annee, setAnnee] = useState(depart.getFullYear());
  const [mois, setMois] = useState(depart.getMonth());
  const [debut, setDebut] = useState(debutInitial);
  const [fin, setFin] = useState(finInitiale);
  const [heure, setHeure] = useState(heureInitiale.slice(0, 2));
  const [minute, setMinute] = useState(MINUTES.includes(heureInitiale.slice(3, 5)) ? heureInitiale.slice(3, 5) : '00');

  const changerMois = (pas: number) => {
    const d = new Date(annee, mois + pas, 1);
    setAnnee(d.getFullYear());
    setMois(d.getMonth());
  };
  // Pas de retour avant le mois en cours
  const maintenant = new Date();
  const moisPasse = annee * 12 + mois <= maintenant.getFullYear() * 12 + maintenant.getMonth();

  const choisir = (jour: string) => {
    if (mode === 'date') return setDebut(jour);
    // Période : premier appui = début, second = fin ; un appui avant le début recommence
    if (!debut || fin || jour < debut) {
      setDebut(jour);
      setFin('');
    } else {
      setFin(jour);
    }
  };

  // Grille du mois, semaines commençant le lundi
  const decalage = (new Date(annee, mois, 1).getDay() + 6) % 7;
  const nbJours = new Date(annee, mois + 1, 0).getDate();
  const cases: (string | null)[] = [...Array<null>(decalage).fill(null), ...Array.from({ length: nbJours }, (_, i) => iso(annee, mois, i + 1))];
  while (cases.length % 7) cases.push(null);

  const consigne = mode === 'date' ? null : !debut || fin ? 'Touchez la date de début' : 'Touchez la date de fin';
  const pret = mode === 'date' ? !!debut : !!debut && !!fin;

  return (
    <Modal transparent animationType="fade" onRequestClose={onFermer}>
      <Pressable style={s.voile} onPress={onFermer}>
        <Pressable style={s.fenetre} onPress={() => {}}>
          <ScrollView contentContainerStyle={{ gap: 12 }}>
            <View style={s.entete}>
              <Pressable accessibilityRole="button" accessibilityLabel="Mois précédent" hitSlop={10} disabled={moisPasse} onPress={() => changerMois(-1)}>
                <Ionicons name="chevron-back" size={24} color={moisPasse ? couleurs.bordure : couleurs.texte} />
              </Pressable>
              <Text style={s.mois}>{`${MOIS[mois]} ${annee}`}</Text>
              <Pressable accessibilityRole="button" accessibilityLabel="Mois suivant" hitSlop={10} onPress={() => changerMois(1)}>
                <Ionicons name="chevron-forward" size={24} color={couleurs.texte} />
              </Pressable>
            </View>
            {consigne && <Text style={s.consigne}>{consigne}</Text>}

            <View style={s.grille}>
              {JOURS.map((j, i) => (
                <Text key={`${j}${i}`} style={s.nomJour}>
                  {j}
                </Text>
              ))}
              {cases.map((jour, i) => {
                if (!jour) return <View key={`vide${i}`} style={s.case} />;
                const passe = jour < min;
                const extremite = jour === debut || jour === fin;
                const dedans = mode === 'periode' && !!debut && !!fin && jour > debut && jour < fin;
                return (
                  <Pressable key={jour} disabled={passe} onPress={() => choisir(jour)} style={[s.case, dedans && s.caseDedans]}>
                    <View style={[s.rond, extremite && s.rondChoisi]}>
                      <Text style={[s.jour, passe && s.jourPasse, extremite && s.jourChoisi, jour === min && !extremite && s.jourAujourdhui]}>
                        {Number(jour.slice(8))}
                      </Text>
                    </View>
                  </Pressable>
                );
              })}
            </View>

            {avecHeure && (
              <View style={{ gap: 8 }}>
                <Text style={ui.libelle}>Heure</Text>
                <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={s.rangee}>
                  {HEURES.map((h) => (
                    <Pastille key={h} texte={`${h} h`} actif={h === heure} onPress={() => setHeure(h)} />
                  ))}
                </ScrollView>
                <View style={s.rangee}>
                  {MINUTES.map((m) => (
                    <Pastille key={m} texte={m} actif={m === minute} onPress={() => setMinute(m)} />
                  ))}
                </View>
              </View>
            )}

            <Bouton titre="Valider" desactive={!pret} onPress={() => onValider(debut, fin, `${heure}:${minute}`)} />
            <Bouton titre="Annuler" variante="discret" onPress={onFermer} />
          </ScrollView>
        </Pressable>
      </Pressable>
    </Modal>
  );
}

function Pastille({ texte, actif, onPress }: { texte: string; actif: boolean; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={[s.pastille, actif && s.pastilleActive]}>
      <Text style={[s.pastilleTexte, actif && { color: couleurs.surMarque }]}>{texte}</Text>
    </Pressable>
  );
}

const s = StyleSheet.create({
  declencheur: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  valeur: { flex: 1, fontSize: 16, color: couleurs.texte },
  resume: { fontSize: 13, color: couleurs.discret },
  voile: { flex: 1, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', padding: 16 },
  fenetre: { backgroundColor: couleurs.carte, borderRadius: rayons.grand, padding: 16, maxHeight: '90%' },
  entete: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  mois: { fontSize: 17, fontWeight: '700', color: couleurs.texte, textTransform: 'capitalize' },
  consigne: { fontSize: 13, color: couleurs.discret, textAlign: 'center' },
  grille: { flexDirection: 'row', flexWrap: 'wrap' },
  nomJour: { width: `${100 / 7}%`, textAlign: 'center', fontSize: 12, fontWeight: '600', color: couleurs.discret, paddingVertical: 4 },
  case: { width: `${100 / 7}%`, height: 44, alignItems: 'center', justifyContent: 'center' },
  caseDedans: { backgroundColor: couleurs.marqueClair },
  rond: { width: 38, height: 38, borderRadius: 19, alignItems: 'center', justifyContent: 'center' },
  rondChoisi: { backgroundColor: couleurs.marque },
  jour: { fontSize: 15, color: couleurs.texte },
  jourPasse: { color: couleurs.bordure },
  jourChoisi: { color: couleurs.surMarque, fontWeight: '700' },
  jourAujourdhui: { color: couleurs.marque, fontWeight: '700' },
  rangee: { flexDirection: 'row', gap: 8 },
  pastille: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: rayons.petit, borderWidth: 1, borderColor: couleurs.bordure },
  pastilleActive: { backgroundColor: couleurs.marque, borderColor: couleurs.marque },
  pastilleTexte: { fontSize: 14, color: couleurs.texte },
});
