# Gestion du personnel

Application web de gestion des ressources humaines développée pour l'ANEFIP (Djibouti). Elle
centralise les dossiers du personnel, les contrats, les congés, la présence (pointeuse) et la
paie, avec un organigramme et des droits d'accès attribués compte par compte.

C'est un outil de **gestion du personnel**, pas un portail employé : les comptes sont réservés au
service du personnel, à la direction et à l'administrateur. La plupart des employés n'ont pas de
compte et sont gérés par le service du personnel.

> **Paie** : les bulletins ne doivent pas servir à un vrai versement de salaire tant qu'un
> comptable n'a pas confirmé les taux et un point ouvert sur l'IRPP. Voir
> [docs/points-a-verifier-paie.md](docs/points-a-verifier-paie.md).

## Fonctionnalités

- **Tableau de bord** : ce qu'il y a à faire, selon les droits du compte (DG, service du personnel,
  paie) : attestations de congé à faire signer, justificatifs à décider, fiches de paie à valider,
  contrats qui se terminent, fiches à compléter ; la présence de la dernière semaine importée ; et,
  pour la paie, les variables du mois écoulé (absences, retards, congés sans solde, mises à pied) avec
  un lien vers le rapport et son export Excel. La file de travail est la même pour tous les comptes
  d'un même profil. Les cartes prennent la couleur de leur état (le taux de présence passe du vert à
  l'orange puis au rouge sous 95 % et 90 %), et trois graphiques montrent la tendance : le taux de
  présence des 8 dernières semaines (une semaine sans pointage importé reste un trou, jamais un 0 %),
  l'effectif par unité et la masse salariale des 6 derniers mois (affichée dès qu'il y a deux mois de
  paie dans l'application).
- **Personnel** : fiche employé (état civil, coordonnées, photo), données sensibles protégées
  (pièce d'identité, CNSS, banque), dossier de pièces (contrat, diplôme, CV, certificat médical…)
  et historique disciplinaire et de carrière (avertissement, mise à pied, promotion, mutation,
  formation…). Une attestation de travail, numérotée et gardée au registre avec celles du congé,
  se délivre depuis la fiche ou la liste des employés en poste.
- **Structure** : départements hiérarchiques (Direction, Division, Département, Service) avec
  responsable, et organigramme exportable en PDF. Chaque employé est aussi rattaché à une
  **antenne** (le siège ou une antenne régionale), simple information de localisation tenue par le
  service du personnel : filtre de la liste des employés et du rapport de présence (Excel et PDF
  compris), effectif par antenne au tableau de bord.
- **Contrats** : CDI, CDD, stage, consultant, avec le salaire de base qui alimente la paie.
- **Congés** : congé annuel, maladie, sans solde, événement familial. L'employé rapporte sa
  lettre de demande visée par son chef ; le service du personnel la saisit, ce qui établit
  l'attestation et son récapitulatif, puis enregistre la signature du directeur général qui acte
  le congé. Les scans de la lettre et de l'attestation signée sont facultatifs, conservés avec
  la demande s'ils sont joints. Les jours s'acquièrent chaque mois (2,5 jours, soit 30 par an), se
  décomptent en jours ouvrés (hors weekend et jours fériés) et se reportent d'une année sur l'autre.
- **Présence** : import des événements de la pointeuse (CSV) et de son annuaire (xlsx), saisie
  manuelle (qui prévaut sur l'import), rapport d'assiduité (présent, retard, absence, congé, mise
  à pied…) paginé, avec synthèse, filtres partageables par adresse, détail du jour au clic et export
  PDF ou Excel,
  justificatifs d'absence avec pièce jointe et décision, calendrier des jours fériés. Un jour
  ouvré sans aucun pointage importé de la pointeuse n'est pas compté en absence : il est signalé
  « aucune donnée ». Un employé **dispensé de pointage** (case de sa fiche) ne badge pas : il n'est
  compté ni présent, ni en retard, ni absent, et le rapport indique qui est dispensé. L'import de la pointeuse se fait chaque semaine : l'écran d'import garde la
  période couverte par chaque fichier, et un rappel s'affiche au-delà de sept jours. En option, les
  pointages se **synchronisent automatiquement chaque minute** avec le logiciel de la pointeuse
  (ZKBio Time / BioTime) : voir `docs/synchronisation-pointeuse.md`.
- **Paie** : génération mensuelle de brouillons d'après le contrat, ajustements, validation,
  historique et bulletins PDF. Cotisations CNSS (parts salariale et patronale) et IRPP au barème
  progressif de Djibouti. Préparer et valider la paie sont deux droits distincts.
- **Comptes et droits** : l'administrateur attribue des droits (ou des profils pré-remplis) ;
  les positions de directeur général et de manager découlent de l'organigramme. Voir
  [docs/roles-et-droits.md](docs/roles-et-droits.md).
- **Paramètres** : nom, logo et couleurs de l'application, textes de la page de connexion,
  coordonnées et en-tête des documents (avec sa traduction arabe), signataire, Direction générale, temps de travail
  (weekend, heure de début, tolérance de retard, jours de congé par mois) et ouverture de
  l'inscription publique (fermée par défaut).
- **Connexions** (administrateur) : pointeuse ZKBio Time et messagerie SMTP, avec un test de chaque connexion.
  Ces réglages priment sur le fichier `.env`, dont les mots de passe n'ont plus à être modifiés sur le serveur.

## Technologies

Laravel 13 et PHP 8.3, Livewire 3 avec Volt, Tailwind CSS et Vite, MySQL 8, authentification
Laravel Breeze, [spatie/laravel-permission](https://spatie.be/docs/laravel-permission) pour les
rôles et droits, [laravel-dompdf](https://github.com/barryvdh/laravel-dompdf) pour les PDF.
Tests avec PHPUnit.

## Installation en développement

Prérequis : Docker et Node.js (le build des assets se fait hors du conteneur).

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan roles:assigner-admin test@example.com
npm install && npm run build
```

L'application répond sur <http://localhost:8000>. Le `--seed` crée un compte de test
(`test@example.com`, mot de passe `password`) : **réservé au développement**, il devient
administrateur avec la dernière commande. Pendant le développement, `npm run dev` lance Vite avec
rechargement à chaud.

Le service `scheduler` du `docker-compose.yml` exécute les tâches planifiées.

### Importer les données existantes

Pour repartir d'une sauvegarde (base et pièces jointes) plutôt que d'une base vide, après
l'installation ci-dessus. Les deux fichiers sont ignorés par git (`*.sql`, `*.tar.gz`) : ils
contiennent des données du personnel et ne doivent jamais être ajoutés au dépôt.

1. Placer `donnees.sql` (dump MySQL) et `fichiers.tar.gz` (dossier `storage/app/`) à la racine du
   projet, conteneurs démarrés (`docker compose up -d`).
2. Importer la base. Le dump supprime et recrée toutes les tables : les données actuelles, dont
   le compte de test du `--seed`, sont **remplacées**.

   ```bash
   docker compose exec -T mysql mysql -uroot -proot gestion_personnel < donnees.sql
   ```

3. Extraire les fichiers (photos, pièces des dossiers, justificatifs d'absence, formulaires de
   congé). L'archive contient des chemins `storage/app/...` et doit s'extraire depuis la racine du
   projet. `--exclude` conserve les `.gitignore` du dépôt.

   ```bash
   tar -xzf fichiers.tar.gz --exclude='.gitignore'
   ```

4. Appliquer les migrations éventuellement postérieures à la sauvegarde. La table `migrations` est
   importée avec le dump, seules les nouvelles sont exécutées.

   ```bash
   docker compose exec app php artisan migrate
   ```

Les comptes et mots de passe sont ceux de la sauvegarde : le compte `test@example.com` n'existe
plus. Pour donner les droits d'administration à un compte importé :
`docker compose exec app php artisan roles:assigner-admin email@exemple.com`.

## Tests

```bash
docker compose exec app php artisan test
```

Les tests utilisent SQLite en mémoire (voir `phpunit.xml`) et ne touchent pas à la base MySQL.

## Commandes artisan

| Commande | Rôle |
| --- | --- |
| `conges:accumuler-soldes` | Crédite les jours de congé du mois à chaque employé actif. Planifiée le 1er de chaque mois, sans doublon. |
| `conges:regulariser-soldes` | Complète les soldes manquants jusqu'au mois en cours. |
| `employes:importer-liste fichier.xlsx` | Aligne les fiches employés sur la liste officielle : sans `--appliquer`, simple simulation ; avec, supprime les anciennes fiches et les comptes (sauf administrateurs) et crée celles de la liste. Faire une sauvegarde avant. |
| `pointeuse:importer-annuaire fichier.xlsx` | Crée les fiches employés depuis l'annuaire de la pointeuse (`--simulation` pour tester). |
| `pointeuse:tester-connexion` | Vérifie la connexion au logiciel de la pointeuse et montre les pointages du jour, sans rien enregistrer. |
| `pointeuse:synchroniser [--jours=N]` | Importe les pointages du jour (et des N jours précédents) depuis le logiciel de la pointeuse ; planifié chaque minute. |
| `roles:assigner-admin email` | Attribue le rôle administrateur à un compte existant. |

## Configuration métier

- [config/personnel.php](config/personnel.php) : valeurs par défaut du temps de travail (weekend
  vendredi et samedi, début à 08:00, tolérance de 15 minutes, 2,5 jours de congé par mois). Les
  réglages faits dans l'écran *Paramètres* priment.
- [config/paie.php](config/paie.php) : taux CNSS et tranches de l'IRPP, jamais écrits en dur dans
  le code. Corriger ce fichier suffit quand la réglementation change.

## Mise en production

Une configuration Docker de production est fournie : PHP-FPM, nginx, MySQL, le scheduler et Caddy,
qui gère le HTTPS (certificat Let's Encrypt automatique, ou certificat local pour un réseau
interne). Au démarrage, les migrations sont appliquées. Le fichier `docker-compose.prod.yml`
n'a besoin d'aucun fichier d'environnement ni de fichier monté : il se lance en ligne de commande
comme dans Portainer, avec les mêmes variables (modèle : `.env.production.example`).

### Avec Portainer

1. *Stacks → Add stack → Repository* : URL du dépôt (avec identifiants ou jeton d'accès s'il est
   privé), branche `main`, *Compose path* `docker-compose.prod.yml`. Les images se construisent sur
   le serveur (premier démarrage : plusieurs minutes).
2. *Environment variables* (mode avancé : coller le contenu du modèle) : `APP_KEY`, `APP_URL`,
   `APP_DOMAIN`, `APP_TLS`, `DB_PASSWORD`, `DB_ROOT_PASSWORD` sont obligatoires, le reste a une valeur
   par défaut. Pas d'espace, de guillemet ni de `$` dans les mots de passe. Générer la clé :
   `echo "base64:$(openssl rand -base64 32)"`.
3. *Deploy the stack*. Si les ports 80 et 443 sont pris par un autre service, changer `HTTP_PORT` et
   `HTTPS_PORT`, ou retirer le service `caddy` et placer le conteneur `web` derrière le proxy existant.
4. Mise à jour : *Pull and redeploy* sur la stack. Les migrations s'appliquent au redémarrage.

Les commandes `artisan` ci-dessous se lancent depuis *Containers → conteneur `app` → Console*
(utilisateur `www-data`, sans le préfixe `$dc exec -u www-data app`). L'import d'un dump demande une
redirection de fichier : en SSH sur le serveur, `docker exec -i <stack>-mysql-1 sh -c '…' < sauvegarde.sql`.

### En ligne de commande

```bash
cp .env.production.example .env.production
# renseigner APP_KEY, APP_URL, APP_DOMAIN, APP_TLS, DB_PASSWORD, DB_ROOT_PASSWORD et MAIL_*
docker compose -f docker-compose.prod.yml --env-file .env.production up -d --build
```

### Première mise en service

Avec une base vide, les rôles, puis le premier compte administrateur. L'inscription publique
est fermée, le compte se crée donc en ligne de commande.

```bash
dc="docker compose -f docker-compose.prod.yml --env-file .env.production"
$dc exec -u www-data app php artisan db:seed --class=RoleSeeder --force
$dc exec -u www-data app php artisan db:seed --class=ParametresApplicationSeeder --force
$dc exec -u www-data -e HOME=/tmp app php artisan tinker --execute 'App\Models\User::create(["name" => "Administrateur", "email" => "admin@exemple.com", "password" => "mot-de-passe-fort"]);'
$dc exec -u www-data app php artisan roles:assigner-admin admin@exemple.com
```

Pour repartir d'une sauvegarde plutôt que d'une base vide (pile démarrée, donc déjà migrée), importer le
dump, qui supprime et recrée toutes les tables, puis remplacer le compte administrateur de la sauvegarde :

```bash
$dc exec -T mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 "$MYSQL_DATABASE"' < sauvegarde.sql
$dc exec -u www-data -e HOME=/tmp app php artisan tinker --execute '$u = App\Models\User::where("email", "admin@rh.test")->firstOrFail(); $u->forceFill(["email" => "admin@exemple.com", "password" => "mot-de-passe-fort"])->save();'
```

Ne lancez pas `db:seed` sans `--class` en production : il créerait le compte de test.
Les données vivent dans les volumes Docker `mysql-data` (base) et `storage-data` (photos,
justificatifs, documents). Mise à jour en ligne de commande : récupérer le nouveau code (`git pull`),
puis relancer la commande `up -d --build`.

### Sauvegardes

`docker/sauvegarde.sh` écrit un dump compressé de la base et une archive des pièces jointes, garde
14 jours de sauvegardes (celles du 1er du mois, un an) et peut les copier sur une autre machine
(`SAUVEGARDE_DISTANT`, indispensable : une sauvegarde qui reste sur le serveur ne protège pas de sa
perte). Elle ne laisse aucun fichier à moitié écrit et sort en erreur si le dump est incomplet. À
planifier avec `crontab -e`, depuis le dossier du projet :

```bash
30 1 * * * cd /chemin/gestionPersonnel && SAUVEGARDE_DISTANT=utilisateur@hote:/sauvegardes/gp ./docker/sauvegarde.sh >> "$HOME/sauvegarde.log" 2>&1
```

Les options et la restauration sont détaillées en tête du script. Les fichiers produits contiennent des
données du personnel : ni e-mail, ni dépôt git.

## Documentation

- [docs/roles-et-droits.md](docs/roles-et-droits.md) : catalogue des droits, positions déduites de
  l'organigramme, circuit des congés, où chaque règle est appliquée dans le code.
- [docs/format-import-pointages.md](docs/format-import-pointages.md) : formats des fichiers de la
  pointeuse (CSV des pointages, xlsx de l'annuaire) et règles de traitement.
- [docs/points-a-verifier-paie.md](docs/points-a-verifier-paie.md) : sources des taux, point
  ouvert sur l'article 14 du CGI et hypothèses du calcul de paie.

## Organisation du code

| Dossier | Contenu |
| --- | --- |
| `app/Livewire/` | Écrans de l'application, un composant par page |
| `app/Services/` | Logique métier : calcul de paie, jours ouvrés, période de congé, import des pointages, organigramme |
| `app/Enums/` | Droits, profils, statuts et types (congé, présence, paie, contrat…) |
| `app/Policies/` | Règles d'accès par ressource |
| `app/Http/Controllers/` | Génération des PDF et téléchargement des pièces |
| `app/Console/Commands/` | Commandes artisan listées plus haut |
| `docker/` | Dockerfiles et configurations nginx, PHP et Caddy |
