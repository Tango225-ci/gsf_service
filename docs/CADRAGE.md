# GSF Service — Document de cadrage

> Dernière mise à jour : 24 novembre 2026 · Statut : **cadrage en cours, aucun code écrit**
> Maquettes et architecture (page interactive) : https://claude.ai/artifact/KriCzstC3PomsTeaHYwzZV
> Source de cette page : [gsf-maquettes.html](gsf-maquettes.html), version 0.8

---

## 1. Le concept

GSF Service est un **service de conciergerie en Côte d'Ivoire**.

- **Pour qui** : les Ivoiriens de la **diaspora** (vacances, démarches à distance, gestion de terrains), et aussi les **résidents en Côte d'Ivoire** qui manquent de temps pour leurs courses et démarches.
- **Principe** : le client ne réserve pas lui-même dans un catalogue de biens. Il **exprime un besoin** (critères, dates, options), et **GSF trouve la solution** dans son réseau de partenaires, puis s'occupe de tout.
- **Plateforme pour GSF uniquement** : il n'y a qu'une seule entreprise sur la plateforme, pas de multi-entreprises.

## 2. Décisions validées

| Sujet | Décision |
|---|---|
| Pays d'opération | **Côte d'Ivoire**, monnaie **FCFA (XOF)**, avec un équivalent en EUR, USD et CAD affiché pour la diaspora |
| Plateforme | Pour **GSF uniquement** |
| Application mobile | **React Native (Expo)**, **une seule app** dont l'interface change selon le rôle (Client, Agent ou Coordinateur) |
| Serveur et web | **Tout en Laravel** : une seule application fait l'API de l'app mobile, le **back-office** (Filament) et le **site vitrine** (Blade) |
| Résidences et véhicules | Ils appartiennent à des **partenaires** de GSF. Les partenaires sont gérés dans le back-office et n'ont **pas d'accès à l'app** |
| Modèle de commande | Demande du client → GSF fait des **propositions** → le client choisit → **acompte** → suivi → **solde à l'arrivée** ou à la livraison |
| Services à prix fixe | Payés **en totalité à la commande** (prestation, frais officiels et frais GSF). Pas d'acompte ni de solde |
| Affectation | **Un seul agent par demande**, pour tous les services qu'elle contient |
| Acompte | **30 % par défaut**, réglable par service, et modifiable par l'agent sur chaque proposition |
| Frais de service GSF | **Montant fixé selon le volume de la prestation, jamais en pourcentage**. Sur une **ligne à part**, payés **en totalité avec l'acompte**. Fixés par l'**agent** dans la proposition ou le devis. Pour les services à prix fixe (sans proposition), montant fixe réglé par GSF dans le back-office |
| Tarifs | Saisis par GSF dans le back-office, **sans développement**. Toujours **visibles par le client** |
| Prestataire de paiement | **À définir plus tard**. L'architecture prévoit un module de paiement indépendant |

### Exemple de calcul (séjour)
| | Montant |
|---|---|
| Prestations (résidence 660 000 + véhicule 420 000 + aéroport 35 000) | 1 115 000 F |
| Frais de service GSF (fixés par l'agent selon le volume, exemple) | 75 000 F |
| **Total** | **1 190 000 F** |
| À la commande : 30 % de la résidence et du véhicule (324 000) + accueil aéroport en totalité (35 000) + frais GSF (75 000) | 434 000 F |
| À l'arrivée : solde de la résidence et du véhicule | 756 000 F |

**Demande mixte** : quand une demande mélange des services à prix fixe et des services sur proposition, la part à prix fixe est payée **en totalité avec l'acompte**. Le solde ne porte que sur les prestations proposées.

## 3. Les rôles

| Rôle | Où | Ce qu'il fait |
|---|---|---|
| **Client** | App mobile | S'inscrit, commande, compare les propositions, paie, suit sa demande, échange avec l'agent, laisse un avis. Enregistre ses terrains dans « Mes biens » |
| **Agent GSF** | App mobile | Traite ses tâches, crée les propositions, met à jour les étapes avec photos, fait les états des lieux et les visites de terrain, encaisse le solde |
| **Coordinateur** | Back-office web et app mobile | Reçoit toutes les demandes et les affecte aux agents, depuis le back-office ou depuis l'app |
| **Manager / Admin** | Back-office web | Pilote l'activité, gère le catalogue, les tarifs, les partenaires, les employés et les finances |
| **Partenaire** | Aucun accès | Propriétaires de résidences et de véhicules. Gérés dans le back-office |

Les comptes agents sont **créés par l'admin uniquement**.

**Affectation** : toutes les demandes sont **centralisées par un coordinateur**, qui les affecte aux agents. Les **géomètres du cabinet GSF sont des agents** comme les autres : le coordinateur leur affecte les demandes foncières. Pas de rôle « Géomètre » à part. Dans l'app, le coordinateur voit les demandes à affecter, choisit un agent parmi des suggestions (selon le type de service, la charge et la zone), ajoute une note, et peut réaffecter une demande en cours. L'agent est notifié.

## 4. Catalogue des services au lancement

Chaque service se configure dans le back-office : formulaire, étapes de suivi, tarifs, acompte, frais.

**Séjour et mobilité**
- Résidence meublée (à partir de)
- Location de véhicule, avec ou sans chauffeur (à partir de)
- Accueil à l'aéroport FHB (prix fixe par formule : berline, SUV, minibus, avec options)

**Démarches administratives**
- Extrait d'acte de naissance, casier judiciaire, certificat de nationalité, légalisation de documents (prix fixe, avec les frais officiels à part)
- Procuration numérique signée dans l'app

**Foncier** : tous les services fonciers sont gérés par le **cabinet de géomètres de GSF**, sans partenaire externe.
- Visite de terrain : **sur devis**. Le client choisit ses prestations (photos, vidéo, drone, GPS, contrôle des bornes, rapport) ; un agent GSF envoie le tarif, et le travail démarre après l'accord du client
- Vérification foncière (prix fixe)
- Dossier ACD (sur devis)
- Bornage et plan topographique, par le cabinet de géomètres de GSF (sur devis)
- Entretien et gardiennage du terrain (par mois)
- Suivi de construction (par mois)
- Paiement de l'impôt foncier (frais fixes + montant de l'impôt)

**Autre demande** : demande libre (sur devis)

Une demande peut regrouper **plusieurs services** (par exemple résidence, véhicule et accueil à l'aéroport). Le formulaire ne montre que les champs du service choisi ; les autres services du séjour s'ajoutent **en bas, de façon facultative**, et leurs champs n'apparaissent qu'une fois ajoutés. Les dates du séjour ne sont demandées qu'une fois. Les dates se choisissent dans un **calendrier**.

## 5. Tarification

Il y a quatre modes, au choix pour chaque service :
1. **Prix fixe** : le client voit le prix exact et paie tout à la commande, sans proposition
2. **Prix à l'unité** (par nuit, par jour, par heure, par mois) : le total se calcule pendant que le client remplit sa demande
3. **À partir de** : un prix indicatif, puis le prix exact dans la proposition
4. **Sur devis** : l'agent envoie un devis détaillé

GSF règle pour chaque service : le mode, les formules, les options et suppléments, les zones, les périodes (haute saison), les frais officiels, l'acompte, et les frais GSF des services à prix fixe (montant fixe). Pour les autres services, l'agent fixe les frais GSF dans la proposition, selon le volume de la prestation. Pour les biens des partenaires, il saisit aussi le prix partenaire et le prix client.

**Le client ne voit jamais** : le coût interne, la marge ni le prix payé au partenaire.

Le client voit les prix à six endroits : catalogue, fiche du service, formulaire de demande, proposition ou devis, récapitulatif avant paiement, reçu.

## 6. Statuts d'une demande

```
Soumise → Prise en charge → Recherche → Propositions envoyées → Proposition acceptée
→ Acompte payé → Préparation → Solde payé → En cours → Terminée → Clôturée
À tout moment : En attente du client · Annulée · Remboursée · Litige
```
Les étapes de terrain propres à chaque service (dépôt en mairie, état des lieux, bornage…) sont configurées dans le back-office, à l'intérieur du statut « Préparation ».

**Étapes indicatives d'un dossier ACD** (à valider avec GSF) : Collecte des pièces → Constitution du dossier → Dépôt de la demande au ministère → Suivi de l'instruction → Signature de l'ACD → Retrait et remise au client.

Le service ACD couvre uniquement la constitution du dossier de demande, son dépôt au ministère et le suivi. Il est assuré par le cabinet de géomètres de GSF. **Aucun partenaire externe** n'intervient.

## 7. Architecture technique

```
App mobile (React Native / Expo)
              |  API REST (Sanctum) + WebSocket (Reverb)
              ↓
Application Laravel : API + back-office (Filament) + site vitrine (Blade)
              /              |                \
   PostgreSQL (Eloquent)   Redis (queues, Horizon)   Cloudflare R2 (fichiers)
   Services externes : Paiement (à définir) · Expo Push · WhatsApp · SMS · Resend (email) · Sentry
```

**Organisation du code** (un seul dépôt, sur le modèle du projet `D:\Projets\taskApp`)
```
server/          Laravel : API, back-office Filament (app/Filament), site vitrine Blade (resources/), traductions FR/EN (lang/)
mobile/          React Native (Expo) : une seule app pour les rôles Client, Agent et Coordinateur
database/        Création de la base PostgreSQL et de son compte (les tables viennent des migrations Laravel)
outils/          Outils installés pour le projet (Composer), sur D:
docs/            Cadrage, schéma, MVP, maquettes
```
Chaque dossier a son `LISEZMOI.md` en français : comment l'installer, le lancer et le tester.

**Côté serveur** : Laravel (dernière version stable), Filament pour le back-office, spatie/laravel-permission pour les rôles, Sanctum pour la connexion de l'app, Reverb pour le temps réel, Horizon pour les tâches de fond. **Hébergement : choisi plus tard, au moment du déploiement.** Pendant le développement, tout tourne sur le PC.

**Côté mobile** (repris de taskApp) : Expo Router avec les écrans dans `src/app/`, le code partagé dans `src/lib/` (appels à l'API avec jeton, session, stockage sécurisé, thème tiré des maquettes) et `src/components/`. Noms de fichiers et de fonctions en français. Pendant le développement, l'app se lance avec **Expo** (Expo Go sur le téléphone, ou le navigateur), pas avec Android Studio : commande `npm run telephone`, qui annonce au téléphone l'adresse Wi-Fi du PC. EAS Build et EAS Update pour la publication. Connexion par code SMS ou email, Google, Apple et Face ID. L'envoi des photos fonctionne aussi hors réseau : elles partent au retour de la connexion.

**Modules de l'application** : auth, rôles, catalogue, demandes, affectation, propositions, suivi, messagerie, paiements, partenaires, notifications, fichiers, journal.

## 8. Modèle de données (entités principales)

Schéma complet, champ par champ : [SCHEMA-BDD.md](SCHEMA-BDD.md) (version 0.1, à valider). Résumé :

- **Comptes** : User, ClientProfile, Beneficiary (proches sur place), Employee (rôle agent, coordinateur, manager ou admin ; compétences et zones), Zone, **ClientAsset** (terrains du client)
- **Affectation** : Assignment (historique des affectations et réaffectations)
- **Suivi terrain** : Inspection (visite de terrain, état des lieux, remise de véhicule), Mandate (procuration), InternalNote
- **Catalogue** : Service, ServiceField (formulaire), ServiceStep (étapes), PriceRule (formules et tarifs), ServiceOption (suppléments)
- **Demandes** : Request (contient plusieurs RequestItem), Proposal, TimelineEvent, Attachment, Message
- **Partenaires** : Partner, PartnerProperty, PartnerVehicle, Payout (reversements)
- **Argent** : Payment (type acompte ou solde, moyen de paiement, payé dans l'app ou sur place)
- **Transverse** : Review, Notification, AuditLog, Setting (taux de change, acompte par défaut)

## 9. Conformité

- Loi ivoirienne n° 2013-450 sur les données personnelles, avec une déclaration à l'**ARTCI**
- **RGPD** pour les clients qui vivent en Europe
- Documents sensibles chiffrés, double authentification pour le personnel, journal de toutes les actions
- Les stores exigent une politique de confidentialité et la suppression du compte depuis l'app

## 10. Points ouverts

- [ ] **Prestataire de paiement** : carte internationale et Mobile Money (Orange, MTN, Moov, Wave). Rappel : Stripe n'ouvre pas de compte à une entreprise ivoirienne
- [ ] **Fournisseur de SMS** pour les codes de connexion (en développement, les SMS sont écrits dans le journal du serveur)
- [ ] **Montants réels** des tarifs (ceux des maquettes sont des exemples)
- [ ] **Taille de l'équipe** d'agents au lancement
- [ ] **Étapes réelles** du dossier ACD et des autres démarches
- [ ] Constituer le **réseau de partenaires** : propriétaires de résidences, loueurs de véhicules

## 11. Prochaines étapes

1. Valider les maquettes (lien en haut de ce document)
2. Valider le schéma de la base de données ([SCHEMA-BDD.md](SCHEMA-BDD.md), proposé le 24/11/2026)
3. Découpage du MVP en tâches : proposé dans [MVP.md](MVP.md) le 26/11/2026, à valider
4. Démarrage du développement. Tous les outils à installer vont dans le dossier du projet sur **D:**. Node.js et l'environnement Android sont déjà sur la machine

## Historique des décisions

| Date | Décision |
|---|---|
| 24/11/2026 | Lancement du cadrage. App mobile React Native, une seule app pour les clients et les agents |
| 24/11/2026 | Modèle conciergerie (GSF cherche pour le client). Acompte à la commande, solde à l'arrivée |
| 24/11/2026 | Côte d'Ivoire. Services ouverts aussi aux résidents, pas seulement à la diaspora |
| 24/11/2026 | Prestataire de paiement reporté à plus tard |
| 24/11/2026 | Ajout de l'accueil à l'aéroport et de la tarification visible par le client |
| 24/11/2026 | Ajout de la catégorie Foncier (visite de terrain, ACD, bornage…) |
| 24/11/2026 | Frais de service GSF : sur une ligne à part, à 10 %, payés avec l'acompte |
| 24/11/2026 | Dossier ACD : constitution du dossier, dépôt au ministère et suivi, par GSF seul. Pas de bornage ni de partenaire externe dans ce service |
| 24/11/2026 | GSF a son propre cabinet de géomètres : il gère tout le foncier (ACD, bornage, visites…). Plus de géomètres ni de notaires partenaires |
| 24/11/2026 | Toutes les demandes sont centralisées par un coordinateur qui les affecte aux agents. Les géomètres du cabinet sont des agents |
| 24/11/2026 | Nouveau rôle Coordinateur, qui affecte les demandes depuis le back-office et depuis l'app mobile |
| 24/11/2026 | Écrans du coordinateur validés : agents suggérés selon le type de service, la charge et la zone. Réaffectation possible d'une demande en cours |
| 24/11/2026 | Services à prix fixe payés en totalité à la commande. Un seul agent par demande |
| 24/11/2026 | Tout le serveur en **Laravel** (API, back-office, site vitrine), à la place de NestJS et Next.js. App mobile toujours en React Native |
| 24/11/2026 | Demande mixte : la part à prix fixe est payée en totalité avec l'acompte, le solde ne porte que sur les prestations proposées |
| 25/11/2026 | Frais de service GSF : plus de pourcentage (fin des 10 %). Montant fixé par l'agent selon le volume de la prestation. Montant fixe réglé dans le back-office pour les services à prix fixe. Acompte (30 %) et haute saison inchangés |
| 26/11/2026 | Encaissement et paiement (lot 5 du MVP) mis de côté pour le moment. Tous les outils à installer vont dans le dossier du projet sur D: |
| 26/11/2026 | App lancée avec Expo (Expo Go, navigateur), pas avec Android Studio. Organisation du code et de l'app mobile reprise du projet taskApp. Composer installé dans `outils/composer` |
| 26/11/2026 | Hébergement choisi plus tard, lors du déploiement. Le développement se fait sur le PC |
| 26/11/2026 | Base de développement sur le PostgreSQL 14 déjà installé : base `gsfservice`, compte `gsf_api` (script `database/00_creer_base.sql`) |
| 27/11/2026 | Lot 0 terminé : Laravel 13, Filament 5, base PostgreSQL complète, rôles, journal des actions, chiffrement, app Expo SDK 58. Le prix à l'unité ne passe pas par une proposition (frais GSF fixes) |
| 27/11/2026 | Services à prix à l'unité (entretien, gardiennage, suivi de construction…) : **acompte puis solde**, comme les services sur proposition. Seul le prix fixe est payé en totalité à la commande |
| 27/11/2026 | Identité : couleurs **rouge, blanc et noir**, logo « GSF · Géomètre Son Femme » (rouge #F42409 ; #D91F07 pour les textes et boutons, plus lisible). Fenêtre de connexion : un client non inscrit est invité à créer son compte |
| 01/12/2026 | Lot 1 développé. Connexion à l'app par code à 6 chiffres (SMS ou email, 10 min, 5 essais). Inscription client confirmée par SMS : le compte n'existe qu'après le code. Personnel : comptes créés par l'admin, **suspendus et jamais supprimés** ; back-office avec mot de passe et **double authentification obligatoire** (application d'authentification, codes de secours). Suppression du compte client : données personnelles effacées, **demandes et paiements gardés sans nom** pour la comptabilité. Téléphone et email non modifiables par le client pour l'instant. Fournisseur de SMS à choisir |
| 13/12/2026 | Lot 1 terminé et essayé sur téléphone. Back-office (lot 2) mis de côté : priorité à l'app mobile. Le catalogue de départ reste celui des données chargées dans la base |
| 13/12/2026 | Lot 3 commencé : catalogue, fiche service, formulaire de demande et « Mes biens » branchés sur l'API. Les montants sont **toujours recalculés par le serveur**. Une demande envoyée ne demande **aucun paiement immédiat** : l'agent confirme, puis le client règle (paiement au lot 5). Échéance de la demande : sa première date. Les documents et la procuration signée viennent à la tâche 3.5 |
| 13/12/2026 | Formulaire de demande : seuls les champs du service choisi ; ajout facultatif des autres services du séjour en bas du formulaire, dates communes demandées une fois ; dates choisies dans un calendrier |
| 13/12/2026 | Lieu (résidence, commune d'une démarche, terrain) : **liste déroulante Ville, puis Commune** quand la ville en a (Abidjan). Les champs du formulaire du catalogue de départ sont remis à jour à chaque passage du seeder |
| 13/12/2026 | Nombre de personnes en **deux compteurs, adultes et enfants**. Résidence meublée : « **Occupants** » (le client n'est pas forcément un voyageur). Accueil à l'aéroport : « **Voyageurs** » |
| 13/12/2026 | Budget du client en **tranches** (résidence : par nuit ; véhicule : par jour), facultatif. Location de véhicule : **lieu de remise en Ville puis Commune**, avec une adresse ou un repère facultatif |
| 13/12/2026 | Chaque rubrique (accueil, catégorie, fiche service) a une **illustration** aux couleurs de GSF, dessinée en SVG et livrée avec l'app. Elles pourront être remplacées par de vraies photos, gérées depuis le back-office |
| 13/12/2026 | ~~Remplacé ci-dessous~~ Services fonciers à tarif par zone (visite de terrain) : **le tarif suit la commune du terrain choisi**, ou sa ville (Abidjan · Cocody → Abidjan). Le client ne choisit plus de zone. Terrain sans commune : à compléter dans « Mes biens » ; zone non couverte : « Autre demande ». Un terrain se modifie depuis « Mes biens » |
| 13/12/2026 | **Visite de terrain sur devis** : plus de prix fixe par ville ou commune. Le client choisit son terrain et les prestations voulues (photos, vidéo, drone, GPS, contrôle des bornes, rapport, précisions) ; un agent GSF envoie le tarif dans une proposition, et la visite est planifiée après l'accord du client. Remplace le tarif par zone |
| 13/12/2026 | **Lot 4 démarré : affectation et tâches dans l'app, sur les vraies demandes.** Le coordinateur voit les demandes reçues (« À affecter » ou « Affectées », filtre par rubrique, les plus urgentes en haut), ouvre la demande avec les réponses du client et ses contacts, et choisit l'agent : suggérés si leurs compétences couvrent tous les services, les moins chargés d'abord. Réaffectation possible, l'ancienne affectation est close. Le client voit « Prise en charge par … ». L'agent voit seulement ses demandes, triées par urgence (retard, échéance du jour ou du lendemain, nouvelles), avec les contacts du client (appel, WhatsApp, email), le proche sur place, la note du coordinateur et tout le suivi |
| 14/12/2026 | **Couleurs des demandes pour l'équipe** (agent et coordinateur) : une couleur par situation. En retard (échéance dépassée) : rouge ; urgente (échéance aujourd'hui ou demain) : orange ; délai proche sans réaction (échéance dans 2 ou 3 jours, rien n'a été fait) : jaune ; nouvelle (pas encore traitée) : bleu ; en cours : noir. Chez le coordinateur, une demande affectée passe en vert, l'alerte de délai restant affichée. Ces couleurs d'état s'ajoutent au rouge, blanc et noir de GSF, réservés à la marque |
| 14/12/2026 | **Couleurs des demandes chez le client** : bleu « En attente d'un agent » tant que la demande n'est pas prise en charge, vert une fois prise en charge, noir quand le client doit agir (à compléter, propositions reçues), gris une fois terminée. Mêmes couleurs que chez l'équipe pour « nouvelle » (bleu) et « affectée » (vert) |
| 14/12/2026 | **Propositions de l'agent (tâche 4.3)**. Service « à partir de » (résidence, véhicule) : l'agent envoie une ou plusieurs **options au choix** (Option A, B…), avec un bien du partenaire ou une description, prix × quantité. Service « sur devis » (visite de terrain, ACD, bornage, autre demande) : un **devis ligne par ligne** (prestation, option, frais officiels). Toujours : frais de service GSF en montant fixe, acompte (par défaut celui du service), validité (3 jours par défaut). Chaque proposition **part chez le client dès que l'agent l'envoie** ; la demande passe à « Propositions envoyées ». L'agent peut la **retirer** tant qu'elle n'est pas acceptée : elle reste dans l'historique, marquée « Retirée ». Seul l'agent affecté propose. Le prix partenaire et la marge restent visibles de l'équipe seulement |
| 14/12/2026 | **Propositions : plusieurs options d'un coup, dans le respect des choix du client.** L'agent prépare jusqu'à 5 options pour un même service et les envoie ensemble ; chacune a son bien (liste déroulante des résidences ou véhicules des partenaires), son tarif, sa quantité et ses frais GSF. **Jamais sous le budget du client** : le tarif unitaire ne descend pas sous le bas de la tranche choisie (au-dessus du haut : simple avertissement). Un bien du partenaire doit **correspondre aux choix du client** : chambres, nombre d'occupants, équipements, commune ou ville (résidence) ; chauffeur, type de véhicule (véhicule). La liste ne montre que les biens conformes et dit pourquoi les autres sont écartés. Avec chauffeur, le tarif proposé inclut le prix du chauffeur. Le serveur vérifie les mêmes règles |
| 14/12/2026 | **Propositions : marque, série, lieu et photos.** Véhicule hors partenaire : **marque** dans une liste des marques du marché (Toyota, Hyundai, Kia, Suzuki, Mercedes-Benz…, « Autre marque ») et **série** (ex. RAV4 2021), obligatoires. Résidence hors partenaire : **lieu** (commune ou quartier, qui doit correspondre au lieu choisi par le client) et **localisation** (quartier, rue, repère), obligatoires ; **lien de carte** facultatif pour toute résidence. Une résidence du partenaire reprend le lieu et l'adresse de sa fiche. **Photos** : jusqu'à 8 par option (galerie ou appareil photo), pour les résidences comme les véhicules ; elles sont stockées hors du dossier public et ne s'ouvrent qu'avec une connexion (l'agent qui les envoie, le coordinateur, l'agent affecté, le client de la demande) |
| 14/12/2026 | **Notifications dans l'app (début de la tâche 6.5, avancée à la demande de l'utilisateur).** Le client est notifié **à chaque changement de sa demande** visible pour lui : prise en charge, nouvel agent, proposition reçue ou retirée, et toute étape future du suivi. Pas de notification pour ce qu'il fait lui-même ni pour les notes internes. Dans l'app : une **cloche** avec le nombre de non lues (accueil et « Mes demandes »), une liste des notifications ; en toucher une la marque lue et ouvre la demande. Le nombre est relu à l'affichage puis chaque minute. **Push et email plus tard** : Expo Go ne reçoit plus les notifications push sur Android, il faudra une version de test de l'app ; l'email attend Resend |
| 14/12/2026 | **Messagerie dans l'app (début de la tâche 6.4).** Un fil de messages par demande entre le client et l'équipe : l'**agent affecté** écrit au client depuis sa tâche (bouton « Message » à côté d'Appeler et WhatsApp), le client répond depuis sa demande ou l'onglet Messages ; le **coordinateur** lit et peut écrire dans tous les fils. Chaque message envoie une **notification** dans l'app (au client, ou à l'agent affecté, à défaut aux coordinateurs) qui ouvre la conversation. Messages marqués « Lu » quand le client ou l'agent affecté ouvre le fil. Texte seulement, 2 000 caractères au plus ; le fil est relu toutes les 8 secondes. Restent : temps réel (Reverb), photos et notes vocales |
| 14/12/2026 | **Le client compare et accepte (tâche 4.4).** Le client voit chaque proposition avec ses photos, son lieu, son lien de carte, son détail (prix × quantité ou lignes du devis), les frais GSF, le total, la part à la commande et le solde ; jamais le prix partenaire. Il en **choisit une par prestation** et les **accepte toutes ensemble** (confirmation), pour figer les montants en une fois ; tant qu'une prestation attend encore ses propositions, il patiente. Une proposition **expirée** (date de validité passée) ne peut plus être acceptée. À l'acceptation : les autres propositions de la prestation sont **écartées** (« déclinées »), la demande passe à « Proposition acceptée » et ses **montants sont figés** : prestations proposées, frais officiels et frais GSF s'ajoutent à la part à prix fixe ; à la commande = acompte de chaque proposition + frais officiels + tous les frais GSF + prix fixe ; solde = reste des prestations proposées. **« Demander d'autres propositions »** ouvre la conversation avec l'agent, avec un message prérempli que le client relit avant d'envoyer. Le paiement de l'acompte reste au lot 5 |
| 14/12/2026 | **Expiration des propositions et alertes de retard (tâche 4.6).** Vérification **toutes les 15 minutes** (tâche planifiée `demandes:alertes`). Une proposition dont la validité est passée devient **expirée** : le client le voit dans son suivi et en est notifié ; l'agent et les coordinateurs sont alertés ; sans autre proposition valable, la demande revient à « Prise en charge » et l'agent propose à nouveau. **Rappel au client** 24 h avant l'expiration de ses propositions. **Alertes à l'équipe**, chacune envoyée une seule fois : demande **non affectée depuis 24 h** (coordinateurs) ; **échéance dans 3 jours ou moins sans rien de proposé** (agent et coordinateurs) ; **échéance dépassée avant le paiement** (agent et coordinateurs). Les alertes restent dans le suivi interne de la demande, jamais montrées au client. L'agent et le coordinateur ont aussi leur **cloche** de notifications. Les retards sur les étapes de suivi (délai cible de chaque étape) viendront avec le lot 6 |
| 14/12/2026 | **Affectation dans le back-office : le lot 4 est terminé.** Menu « Demandes » : toutes les demandes, les plus urgentes en haut (échéance), avec le client, le statut en couleur, l'agent ou « À affecter » en rouge, l'échéance (rouge si dépassée, orange si aujourd'hui ou demain) ; filtres en cours (par défaut), affectation, agent, statut ; recherche par numéro, nom ou téléphone du client ; le nombre de demandes à affecter s'affiche à côté du menu. Bouton **Affecter** ou **Réaffecter** : liste des agents actifs, ★ pour ceux qui ont les compétences de tous les services, les moins chargés d'abord, avec une note pour l'agent. **Mêmes règles que dans l'app** (un seul agent, affectation précédente close, client prévenu). Affectent : le **coordinateur**, et l'**admin** pour le remplacer ; les **managers** consultent seulement. Pas de création de demande dans le back-office : elles viennent de l'app. La fiche complète de la demande viendra avec la tâche 6.6 |
