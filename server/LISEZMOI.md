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

Clients : Aïcha Koné (`aicha@client.test`, +33 6 12 34 56 78, Paris), Moussa Diallo (`diallo@client.test`, Paris, avec un terrain à Bingerville), Mamadou Traoré (`traore@client.test`, Montréal). Trois demandes : un séjour en préparation affecté à Yao, un dossier ACD et un accueil à l'aéroport à affecter.

## Commandes

| Commande | Rôle |
|---|---|
| `php artisan serve --host=0.0.0.0` | Démarre le serveur sur le port 8000 |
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
