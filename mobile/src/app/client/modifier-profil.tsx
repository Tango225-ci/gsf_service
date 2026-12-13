import { router } from 'expo-router';
import { useState } from 'react';
import { SelecteurPays } from '@/components/Pays';
import { Bouton, Champ, ChoixLigne, Ecran, Groupe, Note, Petit } from '@/components/ui';
import { api, messageErreur } from '@/lib/api';
import { LIBELLES_DEVISE } from '@/lib/format';
import { PAYS, type Pays } from '@/lib/pays';
import { useSession } from '@/lib/session';
import type { Devise, Utilisateur } from '@/lib/types';

/**
 * Informations du client : nom, pays et ville de résidence, WhatsApp, devise affichée.
 * Le téléphone et l'email servent à se connecter : ils ne se modifient pas ici.
 */
export default function ModifierProfil() {
  const { utilisateur, mettreAJour } = useSession();
  const profil = utilisateur?.profil;
  const [prenom, setPrenom] = useState(utilisateur?.prenom ?? '');
  const [nom, setNom] = useState(utilisateur?.nom ?? '');
  const [pays, setPays] = useState<Pays | undefined>(PAYS.find((p) => p.nom === profil?.pays_residence));
  const [ville, setVille] = useState(profil?.ville ?? '');
  const [whatsapp, setWhatsapp] = useState(profil?.whatsapp ?? '');
  const [devise, setDevise] = useState<Devise>(profil?.devise ?? 'EUR');
  const [envoi, setEnvoi] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);

  const enregistrer = async () => {
    setEnvoi(true);
    setErreur(null);
    try {
      const u = await api.patch<Utilisateur>('/moi', {
        prenom: prenom.trim(),
        nom: nom.trim(),
        ...(pays ? { pays_residence: pays.nom } : {}),
        ville: ville.trim() || null,
        whatsapp: whatsapp.trim() || null,
        devise,
      });
      mettreAJour(u);
      router.back();
    } catch (e) {
      setErreur(messageErreur(e));
    } finally {
      setEnvoi(false);
    }
  };

  return (
    <Ecran
      titre="Mes informations"
      retour
      piedDePage={<Bouton titre="Enregistrer" icone="checkmark" desactive={!prenom.trim() || !nom.trim()} chargement={envoi} onPress={() => void enregistrer()} />}
    >
      <Champ libelle="Prénom" value={prenom} onChangeText={setPrenom} autoComplete="given-name" />
      <Champ libelle="Nom" value={nom} onChangeText={setNom} autoComplete="family-name" />
      <SelecteurPays libelle="Pays de résidence" valeur={pays?.code ?? null} onChange={setPays} />
      <Champ libelle="Ville" placeholder="Paris" value={ville} onChangeText={setVille} />
      <Champ libelle="WhatsApp (facultatif)" placeholder="+33 6 12 34 56 78" keyboardType="phone-pad" value={whatsapp} onChangeText={setWhatsapp} aide="Pour que votre agent vous joigne facilement." />
      <Groupe libelle="Afficher aussi les prix en">
        {(Object.keys(LIBELLES_DEVISE) as Devise[]).map((d) => (
          <ChoixLigne key={d} libelle={LIBELLES_DEVISE[d]} actif={devise === d} onPress={() => setDevise(d)} />
        ))}
      </Groupe>
      <Petit>
        Téléphone : {utilisateur?.telephone ?? '—'} · Email : {utilisateur?.email ?? '—'}. Ils servent à vous connecter ; pour les changer, contactez GSF Service.
      </Petit>
      {erreur && <Note texte={erreur} ton="retard" />}
    </Ecran>
  );
}
