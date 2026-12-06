# Présenter l'application au client

Guide du présentateur : préparer la démonstration, la dérouler, répondre aux questions. La démonstration
se fait sur une **base fictive** (employés, contrats, présences, congés et paie inventés, organigramme
réel de l'ANEFIP) : la vraie base de travail n'est ni lue ni modifiée.

## 1. Préparer (la veille, puis le matin)

### Passer en mode démonstration

```bash
cd ~/laraproject/gestionPersonnel
docker compose -f docker-compose.yml -f docker-compose.demo.yml up -d --force-recreate app scheduler nginx
```

L'application lit alors `storage/app/demo.sqlite` au lieu de MySQL. Ouvrir <http://localhost:8000>.
La synchronisation automatique de la pointeuse y est coupée, même si elle est active dans `.env` : de vrais
badges ne doivent pas être rattachés à des employés fictifs.

### Remettre les données à neuf

À faire **le matin de la présentation** (toutes les dates se calculent à partir d'aujourd'hui) et après chaque
répétition (les actions faites en direct modifient la base) :

```bash
docker compose exec -u 1000:1000 app sh -c 'rm -f storage/app/demo.sqlite && touch storage/app/demo.sqlite \
  && chmod 666 storage/app/demo.sqlite && php artisan migrate --force \
  && php artisan db:seed --class=DemoSeeder --force && chmod 666 storage/app/demo.sqlite'
```

Les sessions sont perdues : il faut se reconnecter.

### Revenir au travail normal

```bash
docker compose up -d --force-recreate app scheduler nginx
```

### Les comptes (mot de passe : `Demo-2026`)

| Compte | Personne fictive | Ce qu'il montre |
| --- | --- | --- |
| `dg@demo.test` | Abdourahman Idriss Waïs, directeur général | Tableau de bord de direction, signature des attestations, validation de la paie |
| `rh1@demo.test` | Kadra Moussa Ahmed, cheffe du service RH | Saisie des congés, établissement des attestations, présence, import, contrats |
| `rh2@demo.test` | Idriss Houmed Said, gestionnaire RH | Même profil, pour montrer deux comptes RH |
| `paie@demo.test` | Ahmed Hared Ali, comptable | Préparation de la paie et lecture de la présence, sans validation |
| `admin@demo.test` | Yacin Mohamed Aden, administrateur | Comptes utilisateurs, droits, paramètres |

**Astuce : deux sessions en parallèle.** Les cookies sont propres à chaque adresse : ouvrez le DG sur
`localhost:8000`, la RH sur `127.0.0.1:8000`, et un troisième compte dans une fenêtre de navigation privée.
Plus besoin de se déconnecter pour changer de profil.

### Le fichier de pointeuse pour l'import en direct

`~/demo-anefip/pointages-15-16-novembre.csv` contient les pointages du dimanche 15 et du lundi 16 novembre, les
deux jours qui suivent le dernier import de la base. L'importer depuis *Présence → Import pointeuse* ajoute
environ 70 pointages et le tableau de bord se met à jour (dernier jour importé : 16/11). Le fichier reste valable
si la présentation a lieu avant le **vendredi 20 novembre** ; au-delà, il faut en générer un nouveau.

Des captures des principaux écrans (données fictives) sont dans `~/demo-anefip/captures/` : **plan B** si
l'application ne démarre pas. Elles sont prises sans JavaScript : les listes de filtres (mois, année, période)
y montrent leur première valeur, sans conséquence sur les chiffres affichés.

## 2. Check-list avant d'entrer en salle

- [ ] `docker compose ps` : les 4 conteneurs (`app`, `mysql`, `nginx`, `scheduler`) sont **running**.
- [ ] <http://localhost:8000> affiche la page de connexion. Si elle affiche **« File not found. »** ou une
      erreur 502 : `docker compose restart app scheduler nginx`, attendre 10 secondes. Cela arrive quand les
      conteneurs démarrent avant que le dossier du projet soit monté (démarrage de Windows) : le vérifier
      **avant** la réunion, pas pendant.
- [ ] Données remises à neuf le matin même (voir plus haut), puis connexion avec `dg@demo.test` : le tableau
      de bord montre 37 employés, des graphiques, « 2 attestations à faire signer ».
- [ ] Les PDF sont générés une première fois (attestation de congé, bulletin, rapport de présence) : le premier
      est plus lent, les suivants instantanés.
- [ ] Navigateur à 100 % de zoom, barre de favoris masquée, gestionnaire de mots de passe désactivé, fenêtre en
      plein écran. Sur un petit projecteur (1366 × 768), cliquer sur **« Réduire le menu »** pour libérer de la
      largeur.
- [ ] Sans Internet : la police Inter (Google Fonts) est remplacée par celle du système ; l'aspect change un peu
      mais rien ne casse. Avec Internet, ouvrir une fois une page avant la réunion.
- [ ] Les comptes se connectent avec `Demo-2026` (tester `rh1` et `paie`).
- [ ] Ordinateur branché, veille et économiseur d'écran désactivés, notifications coupées.

## 3. Ce qui peut mal tourner

| Risque | Parade |
| --- | --- |
| « File not found. » ou 502 au démarrage | Voir la check-list : `docker compose restart app scheduler nginx` |
| Page lente la première fois (PDF) | Générer chaque PDF une fois avant la réunion |
| Une action en direct change les chiffres | Normal : la remise à neuf rétablit tout ; prévoir 2 minutes si on répète |
| On ouvre par erreur la vraie base | Les comptes réels n'ont pas d'adresse `@demo.test` ; revenir au mode démo avec la commande de la section 1 |
| Fichier d'import refusé | Utiliser le CSV fourni, sans l'ouvrir ni le réenregistrer dans Excel (il change les séparateurs) |
| Rien ne marche | Plan B : ouvrir les captures de `~/demo-anefip/captures/` |
| Un écran montre « ? » dans la grille de présence | C'est voulu : jour ouvré sans pointage importé, non compté en absence (voir questions) |

## 4. Déroulé (environ 30 minutes)

Les phrases à dire, écran par écran, sont dans [script-de-presentation.md](script-de-presentation.md).

Public mixte : la direction veut voir le contrôle et le gain ; la RH et la paie veulent voir le travail au
quotidien. Chaque étape commence par le problème résolu, puis le geste.

| # | Durée | Qui | Ce qu'on montre | Ce qu'on dit |
| --- | --- | --- | --- | --- |
| 1 | 2 min | — | Diaporama : le contexte et les modules | « Un seul outil pour les dossiers, les contrats, les congés, la présence et la paie. » |
| 2 | 5 min | **DG** | **Tableau de bord** : les cartes (effectif, présence, congés, masse salariale), les trois graphiques, la liste « À traiter ». Cliquer une colonne de présence : on arrive sur le rapport de la semaine. | « Le matin, la direction voit ce qui attend sa signature, la paie à valider, les contrats qui se terminent. Les couleurs signalent les écarts. » |
| 3 | 3 min | DG | **Organigramme** (déplier une direction, *Exporter en PDF*), puis **Employés** et une **fiche** (Idil Omar Said) : poste, contrat en cours, congés, présence, bulletins, attestation de travail | « Toute l'information d'une personne au même endroit, et l'organigramme est la source des droits. » |
| 4 | 6 min | **RH** puis **DG** | **Congés** : *Saisir une demande* (employé, type, dates) : l'attestation est établie et numérotée aussitôt ; ouvrir le PDF bilingue français-arabe ; passer au DG : *Signature reçue* ; le congé est acté, le solde baisse sur la fiche | « On garde le circuit papier de l'agence : lettre signée du chef, attestation signée du DG. L'application numérote, calcule les jours ouvrés et tient les soldes. » |
| 5 | 6 min | RH | **Présence** : *Rapport de présence* (filtres, cellules cliquables, *Exporter en Excel*), **Justificatifs d'absence**, puis **Import pointeuse** : importer `pointages-15-16-novembre.csv`, revenir au tableau de bord | « Un import par semaine suffit. Un jour sans import n'est jamais compté en absence. » |
| 6 | 5 min | **Paie** puis **DG** | **Génération de la paie** : brouillons du mois, ajuster une prime ; passer au DG : valider ; télécharger un bulletin PDF ; *Historique de la paie* | « Celui qui prépare ne valide pas. Les variables du mois (absences, retards) sont prêtes à reporter dans Sage Paie. » |
| 7 | 2 min | **Admin** | **Comptes utilisateurs** : profils (Service du personnel, Paie…), droits ; **Paramètres** : en-tête des documents | « Chacun voit ce que ses droits permettent. Le DG se déduit de l'organigramme. » |
| 8 | 3 min | — | Diaporama : état d'avancement et prochaines étapes ; questions | Voir « Ce qu'il faut dire sur les limites » |

Pièges à éviter en direct : ne pas cliquer sur les icônes de suppression, ne pas ouvrir *Génération de la paie* sans
vérifier le mois affiché, ne pas changer de compte au milieu d'une action (utiliser les sessions parallèles).

## 5. Ce qu'il faut dire sur les limites (honnêteté = crédibilité)

- **Données fictives.** Les chiffres de la démonstration sont inventés. Les 132 employés de l'ANEFIP sont déjà
  dans l'application (export de la pointeuse), mais leurs contrats, matricules et dates d'embauche restent à
  compléter : c'est la première étape après la démonstration.
- **Import de la pointeuse.** L'application lit un CSV (`matricule_pointeuse;date;heure;type`). Le format exact
  de l'export du ZKTeco n'est pas encore connu : avec 5 à 10 lignes d'un vrai export, l'adaptation est rapide.
- **Paie.** Les taux CNSS et le barème IRPP sont en place mais **doivent être confirmés par un comptable** avant
  tout versement réel (`docs/points-a-verifier-paie.md`). La paie reste sur Sage Paie ; l'application prépare les
  variables du mois et un brouillon de comparaison.
- **Pas encore** : journal d'audit (qui a modifié quoi), sauvegardes automatiques, notifications par e-mail,
  mise en production testée sur un serveur.
- **Pas d'espace pour les employés** : c'est un outil du service du personnel et de la direction, par choix.

## 6. Questions probables

| Question | Réponse |
| --- | --- |
| Combien d'utilisateurs ? | Le DG, deux ou trois personnes de la RH et autant pour la paie, pour commencer. |
| Qui voit les salaires ? | Seulement ceux qui ont le droit « contrats » ou « paie » : service du personnel, DG, administrateur. Les responsables d'unité n'y ont pas accès. |
| Le DG est-il un compte spécial ? | Non : c'est le responsable de la Direction générale dans l'organigramme. Changer de DG, c'est changer ce responsable. |
| Et si la pointeuse n'est pas importée ? | Le tableau de bord le rappelle après 7 jours, et le rapport affiche « ? » au lieu d'inventer des absences. |
| Les attestations ressemblent à nos modèles ? | Oui : en-tête et pied de page de l'ANEFIP, texte français et arabe, numérotation par année. |
| Peut-on exporter ? | Rapport de présence en Excel et PDF, organigramme en PDF, récapitulatif de congés et bulletins en PDF. |
| Où sont hébergées les données ? | Aujourd'hui sur cet ordinateur. L'hébergement définitif est à décider ; les fichiers de déploiement existent mais n'ont pas été testés sur un serveur. |
| Que se passe-t-il si un employé est supprimé ? | Un employé qui a des bulletins ne peut pas être supprimé : on le désactive, ses bulletins restent consultables. |
