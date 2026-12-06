# Rôles et droits

Trois choses déterminent ce qu'un compte peut faire.

- **L'administrateur** (rôle `admin`) a **tous les droits**, sans exception, et il est le seul à
  pouvoir en attribuer aux autres comptes.
- **Les droits attribués** un par un depuis *Comptes utilisateurs*, dans un catalogue rangé par
  domaine (voir `app/Enums/Droit.php`). Des profils pré-remplis — Service du personnel, Paie,
  Présence, Administration — cochent un jeu de cases en un clic, que l'administrateur ajuste
  ensuite.
- **Les positions déduites de l'organigramme**, jamais saisies : le **directeur général** est le
  responsable de l'unité désignée comme Direction générale dans les *Paramètres*, et un
  **manager** est le responsable d'au moins une unité. Changer un responsable dans *Départements*
  transfère immédiatement les droits correspondants. Ces positions s'ajoutent aux droits cochés.

## Le catalogue des droits

Chaque module a ses droits propres : voir, créer, modifier, désactiver… ne vont pas ensemble. Un droit
ne vaut que pour ce qu'il dit. Cocher un droit dans *Comptes utilisateurs* coche aussi ceux qu'il suppose
(colonne « Suppose »), de proche en proche : on ne crée pas une fiche sans pouvoir ouvrir la liste.

| Module | Droit | Ce qu'il ouvre | Suppose |
| --- | --- | --- | --- |
| Personnel | `personnel.consulter` | La liste des employés (nom, matricule, poste, département, antenne, statut) et le choix d'un employé dans les autres écrans. Périmètre global ; **n'ouvre pas la fiche détaillée** | |
| Personnel | `personnel.fiche` | La fiche détaillée : identité complète, coordonnées, contact d'urgence, congés, présence du mois | consulter |
| Personnel | `personnel.creer` | Créer une fiche (l'employé est créé actif) | consulter |
| Personnel | `personnel.modifier` | Modifier une fiche existante, sans changer son statut ni son compteur de congé | consulter |
| Personnel | `personnel.desactiver` | Désactiver et réactiver un employé (liste ou interrupteur du formulaire) | consulter |
| Personnel | `personnel.supprimer` | Supprimer une fiche sans fiche de paie | consulter |
| Personnel | `personnel.attestation-travail` | Délivrer et télécharger les attestations de travail | consulter |
| Personnel | `personnel.donnees-sensibles` | Pièce d'identité, CNSS, banque, et contrat sur la fiche | consulter |
| Personnel | `personnel.pieces` | Consulter, ajouter et retirer les pièces du dossier | fiche |
| Personnel | `personnel.discipline` | Consulter et consigner sanctions et faits de carrière | fiche |
| Personnel | `antennes.gerer` | Créer, modifier, désactiver et supprimer les antennes | |
| Contrats | `contrats.consulter` | La liste des contrats et des salaires | |
| Contrats | `contrats.creer` | Enregistrer un contrat | consulter |
| Contrats | `contrats.modifier` | Modifier un contrat | consulter |
| Contrats | `contrats.supprimer` | Supprimer un contrat | consulter |
| Congés | `conges.consulter` | La liste des congés, les soldes et leur export | personnel.consulter |
| Congés | `conges.saisir-pour-autrui` | Saisir une demande de congé pour un employé, retirer une demande ouverte | conges.consulter |
| Congés | `conges.attestation` | Conduire le circuit : établir l'attestation, enregistrer la signature du directeur général qui acte le congé, refuser | conges.consulter |
| Congés | `conges.solde` | Corriger à la main le solde de congé d'un employé, dans son formulaire (avec « modifier » ou « créer ») | conges.consulter |
| Présence | `presence.consulter` | Rapport de présence et ses exports, dont l'export des absences | personnel.consulter |
| Présence | `presence.saisir` | Saisie et correction des pointages | personnel.consulter |
| Présence | `presence.justificatifs` | Enregistrer, accepter ou refuser les justificatifs d'absence | personnel.consulter |
| Présence | `presence.importer` | Import du fichier de la pointeuse | |
| Paie | `paie.consulter` | Historique de la paie, bulletins PDF, indicateurs de masse salariale | |
| Paie | `paie.preparer` | Générer, ajuster et supprimer les brouillons | consulter |
| Paie | `paie.valider` | Valider les fiches de paie | consulter |
| Administration | `structure.gerer` | Structure des départements, sauf la désignation du directeur général (administrateur) | |
| Administration | `comptes.gerer` | Créer les comptes et gérer les comptes ordinaires, sans attribuer de droits ni toucher aux comptes protégés | |
| Administration | `parametres.gerer` | Paramètres de l'application et calendrier des jours fériés, sauf l'unité de la Direction générale (administrateur) | |

Les droits `personnel.gerer` et `contrats.gerer`, trop larges, ont été remplacés par les droits ci-dessus : la
migration `convertir_les_droits_par_module` a donné à chaque compte existant les droits séparés qui reproduisent
exactement ses accès d'avant (qui consultait les dossiers garde la fiche détaillée, qui gérait les fiches garde
création, modification, désactivation et suppression, et la correction du solde de congé). L'administrateur peut
ensuite les retirer un à un.

**Le directeur général** a tous les droits des modules de gestion (tous sauf ceux du groupe Administration), du
poste lui-même : `User::aLeDroit()`. **L'administrateur** a tous les droits.

L'application est un outil de **gestion du personnel** : il n'y a pas d'espace personnel. Aucun
écran « mes congés », « mes absences » ou « mes bulletins » : tout est traité de la même manière
pour tout le monde, par le service du personnel. Les comptes sont donc réservés au service du
personnel, à la direction et à l'administrateur ; la grande majorité des employés n'en a pas.

Le profil *Paie* consulte aussi le rapport de présence (`presence.consulter`), pour reporter les
absences et retards dans le logiciel de paie, mais ne saisit rien et n'ouvre pas les fiches détaillées :
il voit la liste des employés. Être responsable d'une unité (manager) ouvre la saisie de la présence et
des congés de son équipe ; un périmètre global sur la liste des employés ne l'ouvre pas.

Sans aucun droit ni position, un compte ne voit que le tableau de bord, l'organigramme, l'annuaire
des départements et sa propre page de profil (nom, e-mail, mot de passe).

## Ce que les positions apportent d'office

| Fonction | Compte sans droit | Manager | Directeur général | Administrateur |
| --- | --- | --- | --- | --- |
| Tableau de bord, organigramme, annuaire des départements, son profil | oui | oui | oui | oui |
| Consulter la liste des employés | non | son équipe | tous | tous |
| Créer, modifier, désactiver, supprimer une fiche | non | non | oui | oui |
| Données sensibles, contrats et salaires | non | non | oui | oui |
| Gérer les antennes | non | non | oui | oui |
| Ouvrir la fiche détaillée d'un employé | non | son équipe | tous | tous |
| Voir et télécharger les pièces du dossier | non | non | oui | oui |
| Ajouter ou retirer une pièce du dossier | non | non | oui | oui |
| Voir le dossier disciplinaire (sanctions, mises à pied) | non | non | oui | oui |
| Consigner une sanction ou un fait de carrière | non | non | oui | oui |
| Saisir une demande de congé | non | son équipe | tous | tous |
| Conduire le circuit : attestation, signature, refus | non | non | tous | tous |
| Télécharger les pièces d'un congé (lettre, attestation) | non | non | tous | tous |
| Présence | non | son équipe | tous | tous |
| Enregistrer une justification d'absence et sa pièce | non | son équipe | tous | tous |
| Accepter ou refuser une justification | non | son équipe | tous | tous |
| Import pointeuse | non | non | oui | oui |
| Préparer la paie, consulter les bulletins | non | non | oui | oui |
| Valider la paie | non | non | oui | oui |
| Structure des départements | lecture | lecture | lecture | gestion |
| Comptes utilisateurs, paramètres | non | non | non | oui |

Personne ne traite son propre dossier : un compte qui a des droits ne peut pas trancher la
justification d'absence de sa propre fiche employé.

Le directeur général tient donc tout du poste : nommer quelqu'un d'autre responsable de la
Direction générale lui transfère ces droits le jour même, sans toucher aux comptes.

La préparation et la validation de la paie restent séparées : un compte peut préparer sans
valider. C'est le sens du profil *Service du personnel*, qui donne `paie.preparer` sans
`paie.valider`.

Les congés suivent le circuit papier de l'agence, conduit de bout en bout par le service du
personnel : l'employé rédige sa lettre de demande, la fait viser par son chef et la rapporte, le
service la saisit, ce qui établit aussitôt l'attestation et le récapitulatif, le directeur général
signe, et l'enregistrement de cette signature acte le congé. Les scans de la lettre et de
l'attestation signée sont facultatifs et conservés avec la demande s'ils sont joints. Un compte qui
peut saisir une demande sans pouvoir établir l'attestation (un responsable d'unité) laisse la
demande à « attestation à faire signer » sans numéro : le service du personnel l'établit ensuite.
Tant que le congé n'est pas acté, les jours sont réservés sans être décomptés.

## Où c'est appliqué dans le code

| Règle | Fichier |
| --- | --- |
| Catalogue et profils | `app/Enums/Droit.php`, `app/Enums/ProfilDroits.php` |
| Droits et positions | `app/Models/User.php` (`aLeDroit`, `estAdmin`, `estDg`, `estManager`, puis les `peut…()`) |
| Attribution des droits | `app/Livewire/Comptes/Index.php` |
| Fiches employés | `app/Policies/EmployePolicy.php` (`consulter`, `gerer`, `voir`, `voirLaFiche`) |
| Documents du dossier | `app/Policies/DocumentEmployePolicy.php`, téléchargement par `app/Http/Controllers/DocumentEmployeController.php` |
| Sanctions et faits de carrière | `app/Policies/EvenementEmployePolicy.php`, `app/Enums/TypeEvenementEmploye.php` |
| Contrats | `app/Policies/ContratPolicy.php` |
| Paie | `app/Policies/FichePaiePolicy.php` (`preparer`, `valider`, `voir`) |
| Présence | `app/Policies/PointagePolicy.php` |
| Justificatifs d'absence | `app/Policies/JustificatifAbsencePolicy.php` (`creerPour`, `decider`, `voirLaPiece`, `retirer`) |
| Congés | `app/Policies/CongePolicy.php` (`creerPour`, `conduire`, `enregistrerCommeAccorde`, `annuler`, `telechargerLesDocuments`) |
| Étapes du circuit | `app/Enums/StatutConge.php`, `app/Models/Conge.php` (`etablirAttestationPar`, `acterPar`, `refuserPar`) |
| Pièces du circuit | `app/Http/Controllers/RecapitulatifCongesPdfController.php`, `AttestationCongePdfController.php`, `PieceCongeController.php` |
| Décompte en jours ouvrés et date de reprise | `app/Services/Conges/CalculPeriodeConge.php`, `app/Services/CalculJoursOuvres.php` |
| Périmètre d'un manager | `User::employesSupervises()` et `User::departementsSupervises()` |

## Comptes désactivés

Désactiver un employé (case « Employé actif » ou action *Désactiver*) coupe l'accès de son compte :
la connexion est refusée et une session déjà ouverte est fermée au premier écran protégé
(middleware `compte.actif`, aussi rejoué sur les actions d'une page déjà ouverte, déclaré dans
`AppServiceProvider`). Le compte est conservé, ainsi que le dossier de l'employé — congés,
présence et bulletins. Réactiver l'employé rétablit l'accès.

## Attribuer les droits

- Depuis *Comptes utilisateurs*, bouton *Modifier* : interrupteur « Administrateur » ou cases du
  catalogue, avec les profils pour aller vite.
- Retirer une case ferme l'accès correspondant à la connexion suivante de la personne.
- Un compte à qui l'on donne `comptes.gerer` peut créer des comptes mais pas distribuer de droits :
  cette partie du formulaire ne s'affiche que pour un administrateur.
- **Comptes protégés.** Changer le mot de passe, l'adresse ou la fiche liée d'un compte, c'est en prendre les
  accès. Seul un administrateur modifie ou supprime un compte d'administrateur, de directeur général, de
  manager ou qui porte des droits attribués (`UserPolicy::gerer`, `User::estProtege()`). Un gestionnaire de
  comptes gère les comptes ordinaires, mais ne lie pas un compte à la fiche du directeur général.
- **Désigner le directeur général** revient à lui donner tous ses droits : seul un administrateur nomme le
  responsable de la Direction générale (écran *Départements*), la supprime ou choisit son unité (*Paramètres*).
  Les détenteurs de `structure.gerer` et `parametres.gerer` modifient le reste.
- En ligne de commande pour le premier administrateur :
  `docker compose exec app php artisan roles:assigner-admin admin@rh.test`
- Il doit toujours rester au moins un administrateur : l'application refuse de retirer le dernier, et le
  dernier administrateur ne peut pas non plus supprimer son compte depuis son profil.
