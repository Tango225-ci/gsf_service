# Serveur GSF Service

**Laravel 13** · PHP 8.3 · PostgreSQL 14. Une seule application fait tout côté serveur :
- l'**API** de l'app mobile (`/api`, jetons Sanctum) ;
- le **back-office** Filament (`/admin`), pour le coordinateur, les managers et les admins ;
- plus tard, le **site vitrine** (Blade).

Heure de référence : **GMT (UTC)**. Montants en **FCFA entiers**.

## Démarrer sur le PC

1. La base `gsfservice` existe déjà (voir [../database/LISEZMOI.md](../database/LISEZMOI.md)).
2. Dans ce dossier `server` :
   ```powershell
   ..\outils\composer\composer.bat install     # la première fois
   Copy-Item .env.example .env                  # la première fois, puis remplir DB_PASSWORD
   php artisan key:generate                     # la première fois
   php artisan migrate:fresh --seed             # crée les tables et charge les données (efface tout !)
   php artisan serve --host=0.0.0.0 --port=8000
   ```
3. Vérifier : http://localhost:8000/up répond, et http://localhost:8000/admin affiche la connexion du back-office.

`--host=0.0.0.0` permet au téléphone (Expo Go, même Wi-Fi) de joindre l'API.

Composer est celui du projet : `..\outils\composer\composer.bat`, pas un `composer` installé ailleurs.

## Comptes de démonstration (développement uniquement)

Créés par `DemoSeeder`, seulement quand `APP_ENV=local`.

**Back-office** : mot de passe **`gsf-demo`**, puis le code de double authentification. Les comptes de démonstration partagent la clé **`GSFDEMOBACKOFFICEGSFDEMOBACKOFFI`** : dans Google Authenticator (ou une app équivalente), « Saisir une clé de configuration », une seule fois. Elle ne change pas après un `migrate:fresh --seed`. Un vrai compte configure sa propre clé (QR code) à sa première connexion.
Pour des essais sur le PC, on peut la couper avec `ADMIN_DOUBLE_AUTH=false` dans `.env` (puis `php artisan config:clear`). Elle reste active dans les tests et doit l'être en production.

**App** : on se connecte avec le téléphone ou l'email, et un code à 6 chiffres. En développement, aucun SMS n'est envoyé : le code s'affiche dans l'app et il est écrit dans `storage/logs/laravel.log` (« SMS pour … »). Les emails aussi (`MAIL_MAILER=log`).

| Compte | Téléphone | Rôle | Back-office |
|---|---|---|---|
| `admin@gsf.test` | +225 07 00 00 00 01 | Admin | Oui |
| `manager@gsf.test` | +225 07 00 00 00 02 | Manager | Oui |
| `coordinateur@gsf.test` | +225 07 00 00 00 10 | Coordinateur (Mariam C.) | Oui |
| `yao@gsf.test`, `awa.d@gsf.test` | +225 07 00 00 00 11, …12 | Agents (séjour, démarches) | Non |
| `didier@gsf.test`, `awa.s@gsf.test` | +225 07 00 00 00 13, …14 | Agents géomètres du cabinet (foncier) | Non |

Clients : Aïcha Koné (`aicha@client.test`, +33 6 12 34 56 78, Paris), Moussa Diallo (`diallo@client.test`, Paris, avec un terrain à Bingerville), Mamadou Traoré (`traore@client.test`, Montréal). Aucune demande de démo : les demandes sont celles envoyées depuis l'app.

## Commandes

| Commande | Rôle |
|---|---|
| `php artisan serve --host=0.0.0.0` | Démarre le serveur sur le port 8000 |
| `php artisan schedule:work` | Lance les tâches planifiées (à laisser tourner à côté du serveur) : `demandes:alertes` toutes les 15 minutes, nettoyage chaque jour. En production : une tâche cron `schedule:run` chaque minute |
| `php artisan demandes:alertes` | Expire les propositions dépassées et envoie les alertes de retard tout de suite (`App\Support\RequestAlerts`) |
| `php artisan test --compact` | Lance les tests (base SQLite en mémoire, rien à préparer) |
| `vendor\bin\pint --dirty` | Met le code PHP au format du projet |
| `php artisan migrate:fresh --seed` | Recrée la base avec les données de départ (efface tout !) |

## API de l'app (`/api`)

Chemins et clés en français, comme dans l'app. Réponses sans enveloppe `data`.

| Route | Rôle |
|---|---|
| `POST connexion/code` | `{identifiant}` (numéro avec indicatif ou email) → `{inscrit, canal}`. `inscrit: false` : l'app propose de créer un compte |
| `POST connexion/verifier` | `{identifiant, code, appareil}` → `{jeton, utilisateur}` |
| `POST inscription` | Informations du client → code envoyé par SMS. Le compte n'est pas encore créé |
| `POST inscription/confirmer` | `{identifiant: téléphone, code}` → crée le compte client, `{jeton, utilisateur}` |
| `POST deconnexion` | Révoque le jeton de l'appareil |
| `GET / PATCH / DELETE moi` | Compte connecté ; modification du profil ; suppression (clients seulement, données anonymisées) |
| `moi/proches` | Proches sur place du client (liste, ajout, modification, suppression) |
| `GET catalogue` | Catégories et services publiés (tarifs client, formules, options, frais officiels, champs du formulaire), zones (`ville` : id de la ville pour une commune, null pour une ville). Jamais de coût interne |
| `GET services/{slug}` | Fiche d'un service publié |
| `GET / POST demandes` | Demandes du client ; envoi d'une demande (1 à 6 services). Les montants sont recalculés par le serveur (`App\Support\RequestPricing`) |
| `GET demandes/{id}` | Détail d'une demande, avec son suivi visible du client et, par service, ses `propositions` envoyées ou acceptée (sans prix partenaire ; `expiree`) et `propositionAcceptee` |
| `POST demandes/{id}/acceptation` | Client : accepter une proposition par prestation qui en attend (`choix` : ids), toutes ensemble. Écarte les autres, fige les montants (acompte, solde), passe la demande à « Proposition acceptée » |
| `GET equipe/demandes` | Équipe GSF : le coordinateur voit toutes les demandes en cours, l'agent seulement les siennes. Échéance la plus proche en premier. Avec les contacts du client, le proche, la note d'affectation |
| `GET equipe/demandes/{id}` | Détail pour l'équipe, avec tout le suivi (champ `visibleClient`) |
| `POST equipe/demandes/{id}/affectation` | Coordinateur : affecter ou réaffecter (`agent`, `note`). Clôt l'affectation précédente, ajoute « Prise en charge par … » au suivi du client |
| `POST equipe/demandes/{id}/propositions` | Agent de la demande : envoyer 1 à 5 options au choix (`options` : `bien`, `description`, `prixUnitaire`, `quantite`, `coutPartenaire`, `fraisGsf`, `photos` (ids, 8 au plus) ; véhicule hors partenaire : `marque`, `serie` ; résidence hors partenaire : `lieu` (id de zone), `adresse` ; résidence : `carte`) ou un devis (`lignes` : `libelle`, `type` service, option ou frais_officiels, `montant` ; `fraisGsf`), avec `acompte` et `valableJusquau`. Jamais sous le budget du client ; un bien du partenaire doit correspondre à ses choix (`App\Support\ClientWishes`). La demande passe à « Propositions envoyées » |
| `DELETE equipe/propositions/{id}` | Agent de la demande : retirer une proposition pas encore acceptée (statut `withdrawn`) |
| `GET equipe/partenaires` | Équipe : résidences et véhicules actifs des partenaires, avec le prix partenaire. `?service=` : chaque bien indique ce qui l'écarte des choix du client (`ecarts`). Donne aussi la liste des marques de véhicules (`marques`) |
| `POST equipe/photos` | Agent : envoyer une photo (`photo` : jpg, png, webp ou heic, 8 Mo au plus). Rend `{id, url}` ; la photo est rattachée à une proposition à l'envoi de celle-ci |
| `GET fichiers/{id}` | Ouvrir un fichier protégé (photo) : seulement pour celui qui l'a envoyé, le coordinateur, l'agent affecté ou le client de la demande ; sinon 404 |
| `GET conversations` | Fils de messages de l'utilisateur, un par demande (client : ses demandes ; agent : celles qui lui sont affectées ; coordinateur : celles qui ont des messages), avec `avec`, `dernier` et `nonLus` |
| `GET conversations/{demande}` | Le fil d'une demande (`messages` : `texte`, `deMoi`, `duClient`, `auteur`, `lu`, `le`). Le client ou l'agent affecté qui l'ouvre marque lus les messages reçus |
| `POST conversations/{demande}` | Écrire dans le fil (`texte`, 2 000 caractères au plus). Notifie le client, ou l'agent affecté (à défaut les coordinateurs). Rend le fil |
| `GET notifications` | Ses 50 dernières notifications dans l'app (`texte`, `demande` {id, numero, titre}, `lue`, `le`) et le nombre de non lues (`nonLues`). Le client en reçoit une pour chaque événement du suivi visible de lui (`App\Observers\TimelineEventObserver`) |
| `GET notifications/non-lues` | Nombre de notifications non lues (`nonLues`), pour la cloche |
| `POST notifications/{id}/lue` · `POST notifications/lues` | Marquer une notification, ou toutes, comme lue(s). Rend `nonLues` |
| `GET equipe/agents` | Coordinateur : agents actifs, compétences, zones, nombre de dossiers en cours. `?demande=` marque les agents suggérés (`suggere`) |
| `moi/biens` | « Mes biens » : terrains du client. Un terrain lié à une demande ne se supprime pas (409) |

Codes : 6 chiffres, 10 minutes, 5 essais, une seule utilisation. Envois limités à 5 par numéro en 15 minutes. En développement (`APP_ENV=local`), la réponse contient aussi `code_developpement`. Un compte suspendu perd l'accès, même avec un jeton déjà ouvert.

**SMS** : `App\Support\Sms\SmsSender`. En attendant le choix du fournisseur, `LogSmsSender` écrit les SMS dans le journal. Pour brancher un fournisseur, écrire une autre classe et la lier dans `AppServiceProvider`.

## Organisation

| Élément | Contenu |
|---|---|
| `database/migrations/` | Toutes les tables de [../docs/SCHEMA-BDD.md](../docs/SCHEMA-BDD.md), avec des identifiants UUID |
| `database/seeders/` | Rôles, paramètres, zones, catalogue (montants d'exemple), démonstration |
| `app/Models/` | Un modèle par table. `Concerns/Audited.php` : journal automatique des actions |
| `app/Enums/` | Rôles, statuts d'une demande, modes et unités de tarification |
| `app/Support/EncryptedFiles.php` | Stockage chiffré des documents sensibles |
| `app/Providers/Filament/AdminPanelProvider.php` | Configuration du back-office (double authentification obligatoire) |
| `app/Filament/Resources/Employees/` | Back-office « Personnel » : comptes du personnel, réservés à l'admin |
| `app/Filament/Resources/ServiceRequests/` | Back-office « Demandes » : liste (les plus urgentes en haut, filtres), affectation et réaffectation par le coordinateur ou l'admin ; les managers consultent |
| `app/Support/RequestAssignment.php` | Règles d'affectation communes à l'app et au back-office (agents suggérés, charge, réaffectation) |
| `app/Http/Controllers/Api/` | API de l'app : connexion, inscription, profil, proches |
| `app/Support/LoginCodes.php` | Création, envoi et vérification des codes de connexion |

## Règles à respecter

- **Champs jamais envoyés à l'app client** : coût interne, prix partenaire, coût partenaire, coordonnées de paiement et notes des partenaires, notes internes. Ils sont déclarés « cachés » dans les modèles. Le journal des actions les remplace par « [masqué] ».
- **Journal des actions** : les modèles sensibles utilisent le trait `Audited`. Chaque création, modification et suppression est enregistrée dans `audit_logs`, avec son auteur.
- **Documents sensibles** (pièces d'identité, documents fonciers, procurations) : toujours écrits avec `EncryptedFiles`.
- **Frais de service GSF : jamais en pourcentage.**

## Particularités de ce PC (Windows)

- **Horizon** n'est pas installé, car il ne fonctionne pas sous Windows. Les tâches de fond utilisent la base de données (`QUEUE_CONNECTION=database`).
- **Redis** et **Sentry** seront branchés au déploiement.
