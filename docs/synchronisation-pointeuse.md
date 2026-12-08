# Synchronisation automatique avec la pointeuse

L'application peut aller chercher elle-même les pointages dans le logiciel de la pointeuse (ZKBio Time /
BioTime) : **chaque minute**, au lieu d'un fichier à importer chaque semaine. Le retard maximal d'un
pointage dans l'application est d'une minute. Elle est **désactivée par défaut** : l'import du fichier CSV
(voir `format-import-pointages.md`) continue de fonctionner, et sert aussi à rattraper une période manquante.

## Comment ça marche

1. Chaque minute, la commande `pointeuse:synchroniser` (planifiée par le conteneur `scheduler`) se connecte à
   l'API du logiciel, lit **tous les passages de badge de la journée** et les fusionne dans les pointages.
2. Par employé et par jour : le **premier passage est l'arrivée**, le **dernier est le départ**, à condition
   d'être à plus de 10 minutes du premier (un double badgeage n'est pas un départ). Le sens « entrée / sortie »
   du badge est ignoré : ces machines le renseignent mal.
3. **Chaque passage lu est conservé**, pause comprise, un seul exemplaire par employé et par instant : relire la
   journée chaque minute n'en ajoute pas. Le détail d'une journée du rapport de présence les affiche (arrivée,
   départ en pause, retour de pause, départ quand il y en a quatre). Les passages lus avant la mise en place de
   cette conservation ne sont pas retrouvables : seuls l'arrivée et le départ de ces journées sont repris.
4. La fusion ne touche que ce qui change : relire la même journée ne modifie rien. Un pointage **saisi à la
   main** fait toujours foi. Les matricules inconnus de l'application sont mis de côté et signalés.
5. Les pointages de la synchronisation sont regroupés dans **un seul enregistrement par jour** dans l'historique
   de l'écran *Présence → Import pointeuse* (colonne « Importé par : Automatique »).
6. Chaque nuit à 2 h 30, les **3 derniers jours** sont relus : ils récupèrent les pointages arrivés en retard
   (machine restée un moment hors réseau).

Le départ d'une journée en cours est provisoire : c'est le dernier badge lu jusque-là.

## Mise en route

1. Obtenir du client : l'adresse du logiciel (`http://adresse:port`), un **compte en lecture seule** pour
   l'API, et vérifier que le serveur est joignable depuis celui de l'application (même réseau, ou VPN).
2. Se connecter en administrateur, ouvrir *Administration → Connexions* et renseigner la pointeuse : adresse du
   logiciel (`http://192.168.0.28:8081`), compte et mot de passe, puis activer la synchronisation. Le bouton
   **Tester la connexion** essaie les valeurs saisies, sans rien enregistrer ; le mot de passe est chiffré en base
   et ne s'affiche plus. Ces réglages s'appliquent à la minute suivante, sans redémarrage.

   (`Vérifier le certificat HTTPS` se décoche seulement pour un serveur interne en https au certificat auto-signé.)

   Le fichier `.env` reste la valeur de départ : un réglage non renseigné dans l'écran retombe sur lui.

   ```
   POINTEUSE_SYNCHRO_ACTIVE=true
   POINTEUSE_URL=http://192.168.0.28:8081
   POINTEUSE_UTILISATEUR=lecture
   POINTEUSE_MOT_DE_PASSE=...
   POINTEUSE_VERIFIER_SSL=true
   ```

   Après une modification du fichier `.env`, `docker compose up -d --force-recreate app scheduler` la prend en compte.
3. En ligne de commande, **tester la connexion** avec les réglages en service, sans rien enregistrer :

   ```
   docker compose exec app php artisan pointeuse:tester-connexion
   ```

   La commande dit si la connexion, les identifiants et le format des réponses sont bons, montre quelques
   pointages du jour et signale les matricules inconnus.
4. Vérifier que le conteneur `scheduler` tourne (`docker compose ps`), puis ouvrir *Présence → Import
   pointeuse* : l'état de la synchronisation s'y affiche, avec un bouton « Synchroniser maintenant ».

## Surveillance

- L'écran d'import montre la dernière synchronisation réussie, la dernière erreur et les matricules inconnus.
- Sans synchronisation réussie depuis 15 minutes (`POINTEUSE_ALERTE_APRES`), le **tableau de bord** de ceux
  qui ont le droit « Importer les pointages » affiche une alerte. Le rappel d'import hebdomadaire est alors
  remplacé par cette alerte.
- Un matricule lu dans la pointeuse mais inconnu de l'application : renseigner le « matricule pointeuse » de
  la fiche de l'employé (voir l'import de l'annuaire, `pointeuse:importer-annuaire`).
- Le droit nécessaire pour lancer la synchronisation à la main est « Importer les pointages de la pointeuse »
  (`presence.importer`).

## Ce qui est supposé de l'API, à vérifier au premier contact

Le client (`app/Services/Pointages/Synchronisation/ClientBioTime.php`) suit le manuel de l'API BioTime :

- `POST /jwt-api-token-auth/` avec `{"username", "password"}` → `{"token"}` ; les appels suivants portent
  l'en-tête `Authorization: JWT <jeton>` (le jeton est gardé 30 minutes, renouvelé s'il expire) ;
- `GET /iclock/api/transactions/?start_time=…&end_time=…&page=…&page_size=500` → une page de résultats, sous la
  clé `data` (ou `results`), avec `emp_code` (le matricule) et `punch_time` (la date et l'heure), et `next`
  tant qu'il reste des pages.

**Ces noms n'ont pas pu être vérifiés sur le serveur du client** : ils varient d'une version à l'autre. Si
`pointeuse:tester-connexion` signale une réponse inattendue, la page `/api/docs/` du serveur du client décrit
la version installée ; seul `ClientBioTime` est à ajuster. Une autre source (base de données, autre logiciel)
s'ajoute en implémentant `SourcePointeuse` et en la liant dans `AppServiceProvider`.

## Réglages

| Variable | Rôle | Défaut |
| --- | --- | --- |
| `POINTEUSE_SYNCHRO_ACTIVE` | Active la synchronisation | `false` |
| `POINTEUSE_URL`, `POINTEUSE_UTILISATEUR`, `POINTEUSE_MOT_DE_PASSE` | Accès à l'API | — |
| `POINTEUSE_VERIFIER_SSL` | Contrôle du certificat HTTPS | `true` |
| `POINTEUSE_FUSEAU` | Fuseau des heures de la pointeuse | celui de l'application |
| `POINTEUSE_ECART_MINIMAL` | Minutes entre arrivée et départ pour compter un départ | `10` |
| `POINTEUSE_ALERTE_APRES` | Minutes sans succès avant l'alerte | `15` |
| `POINTEUSE_RATTRAPAGE_JOURS` | Jours relus chaque nuit | `3` |
| `POINTEUSE_DELAI_HTTP` | Délai d'attente des appels, en secondes | `15` |

## Limites

- Un pointage **supprimé** dans le logiciel de la pointeuse après avoir été importé n'est pas retiré de l'application.
- Les équipes de nuit (arrivée un jour, départ le lendemain) ne sont pas gérées : une journée va de 0 h à 24 h.
- Le compte de l'API ne doit servir qu'à cela et rester en lecture seule ; ses identifiants ne vivent que dans le `.env`.
