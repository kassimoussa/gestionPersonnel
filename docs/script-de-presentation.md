# Script de présentation : les mots aux bons moments

Complète [demonstration.md](demonstration.md) (préparation, comptes, risques). Ici : **quoi dire, quand**.
Hypothèses : vous vous adressez à la direction, à la RH et à la paie ensemble, en français, au vouvoiement,
pendant environ 30 minutes. Les phrases entre guillemets se disent presque mot pour mot ; le reste est libre.

## 1. La méthode (à lire une fois)

1. **Apprenez peu, mais par cœur.** Pas un discours : une phrase par moment, la phrase d'ancrage. Entre deux
   phrases d'ancrage, vous pouvez parler librement, vous retombez toujours sur vos pieds.
2. **Chaque écran se présente en trois temps** : le **problème** (une phrase), le **geste** (vous cliquez en
   disant six mots : « Je saisis la demande. »), le **résultat** (une phrase). Jamais plus.
3. **Un chiffre par écran.** Le chiffre ancre l'attention et vous évite de chercher vos mots : « 36 fiches à valider ».
4. **Le silence est permis.** Pendant qu'une page charge ou qu'un PDF se génère, ne comblez pas. Respirez, puis
   décrivez ce qui apparaît en premier : « Voilà. »
5. **Montrez plutôt qu'expliquer.** Quand vous cherchez un mot : « Laissez-moi vous le montrer. » Puis cliquez.
6. **Regard** : vers la salle pour les phrases d'ancrage, vers l'écran pour nommer les données.

### Les 7 phrases à connaître par cœur

| # | Moment | Phrase |
| --- | --- | --- |
| 1 | Constat | « Un seul endroit, avec des droits propres à chaque profil. » |
| 2 | Tableau de bord | « Le matin, la direction voit d'un coup d'œil ce qui l'attend. » |
| 3 | Congés | « On garde le circuit papier : l'application numérote, calcule et garde la trace. » |
| 4 | Présence | « Un jour sans pointage importé n'est jamais compté en absence. » |
| 5 | Paie | « Celui qui prépare ne valide pas. » |
| 6 | Droits | « Chacun voit ce que ses droits permettent. » |
| 7 | Fin | « Ce qui est prêt, ce qui dépend de vous, et ce qui reste à construire. » |

### Les fenêtres (à préparer avant d'entrer)

- **Fenêtre A** : `localhost:8000`, connecté en **DG**.
- **Fenêtre B** : `127.0.0.1:8000`, connecté en **RH** (`rh1@demo.test`).
- **Fenêtre C** (navigation privée) : `localhost:8000`, **paie** (`paie@demo.test`) ; en fin de séance, vous la
  basculez en **admin**.
- Le diaporama dans un onglet à part, et `~/demo-anefip/pointages-15-16-novembre.csv` à portée.

Changer de profil, c'est changer de fenêtre : une phrase suffit. « Je passe maintenant du côté du service du
personnel. »

## 2. Ouverture (30 secondes, mot à mot)

*Diapositive 1.*

> « Bonjour à toutes et à tous, et merci de nous recevoir. Je vais vous présenter, en une demi-heure, une
> application qui rassemble la gestion du personnel de l'ANEFIP : les dossiers, les contrats, les congés, la
> présence et la paie. Je commence par le problème qu'elle résout, puis nous passons directement à
> l'application, sur des données fictives. N'hésitez pas à m'interrompre. »

## 3. Le constat et les modules (2 minutes)

*Diapositive 2.*

> « Aujourd'hui, une demande de congé passe par du papier, la présence se lit sur la pointeuse, et la paie se
> fait dans un autre logiciel. Chaque outil fonctionne, mais rien ne les relie. **Un seul endroit, avec des
> droits propres à chaque profil** : voilà l'idée. »

*Diapositive 3.*

> « Six domaines : le personnel, les contrats, les congés, la présence, la paie et le pilotage. Plutôt que de les
> décrire, je vous les montre. »

**Transition** : passez à la fenêtre A. « Commençons par ce que voit le directeur général. »

## 4. Le tableau de bord du DG (5 minutes)

**Gestes** : fenêtre A, *Tableau de bord*.

> « Voici ce que voit le directeur général en arrivant le matin. **Le matin, la direction voit d'un coup d'œil ce
> qui l'attend.** »

Désignez les quatre cartes, de gauche à droite, un chiffre chacune :

> « Trente-sept employés. Une présence de [lire le chiffre] % la semaine dernière. Une personne en congé
> aujourd'hui. Et la masse salariale du mois. »

Descendez sur **À traiter** :

> « Et surtout, ce qui l'attend : deux attestations de congé à faire signer, trente-six fiches de paie à valider,
> un contrat qui se termine sous trente jours. Chaque ligne est un lien : on clique, on traite. »

Désignez le graphique de présence (8 semaines) :

> « La présence des huit dernières semaines. Vert : 95 % et plus. Orange : entre 90 et 95. Rouge : en dessous. »

**Geste** : cliquez la colonne **rouge**. « Un clic, et on arrive sur le détail de cette semaine. » (Revenez au tableau
de bord avec la flèche du navigateur.)

**Transition** : « La direction voit l'ensemble. Voyons de quoi il est fait. »

## 5. L'organigramme et la fiche (3 minutes)

**Gestes** : *Organigramme* (dépliez une direction), puis *Employés*, puis la fiche d'**Idil Omar Said**.

> « L'organigramme de l'agence : chaque direction, chaque service, son responsable. C'est important, parce que
> **c'est l'organigramme qui décide des droits** : le directeur général n'est pas un compte spécial, c'est le
> responsable de la Direction générale. »

Sur la fiche, parcourez de haut en bas en nommant seulement les blocs :

> « Une fiche complète : l'état civil, le poste, le contrat en cours, le solde de congés, la présence du mois, les
> bulletins de paie, les attestations de travail. Tout est au même endroit, et c'est la même fiche pour tout le
> monde. »

**Transition** : « Voyons maintenant le travail quotidien du service du personnel, en commençant par un congé. »

## 6. Les congés : de la demande à la signature (6 minutes)

**Gestes** : fenêtre B (RH), *Congés → Congés du personnel*.

> « Le circuit actuel est conservé : l'employé rapporte sa lettre, visée par son chef. **On garde le circuit
> papier : l'application numérote, calcule et garde la trace.** »

Cliquez **Saisir une demande**. Cherchez « Guedi » (Ismaël Abdillahi Guedi), choisissez **Congé annuel**, puis deux
dates dans quinze jours. (Évitez Kadra Moussa Ahmed : c'est le compte RH, et on ne saisit pas son propre congé.)

> « Je saisis la demande. L'application affiche tout de suite le solde disponible de l'employée. Le week-end,
> c'est-à-dire le vendredi et le samedi, et les jours fériés ne sont pas décomptés. La reprise se calcule
> toute seule. »

Cliquez **Saisir et établir l'attestation**.

> « Et voilà : l'attestation est établie et numérotée aussitôt. »

Cliquez l'icône **Attestation de congé** (PDF) :

> « Voici l'attestation : en français et en arabe, avec l'en-tête de l'agence. Elle part à la signature du
> directeur général. »

**Transition** : fenêtre A. « Du côté du directeur général, la signature est faite sur papier ; il reste à
l'enregistrer. »

Fenêtre A (DG), *Congés du personnel*, ligne d'Ismaël : cliquez **Signature reçue**, laissez la date du jour,
cliquez **Acter le congé**.

> « Une fois l'attestation signée, on enregistre la signature : le congé est acté, et le solde est décompté. Le
> scan est facultatif. »

Ouvrez la fiche d'Ismaël (bloc *Congés 2026*) : « Le solde a baissé. »

## 7. La présence (6 minutes)

**Gestes** : fenêtre B (RH), *Présence → Rapport de présence*.

> « Le rapport de présence : une ligne par employé, une colonne par jour. P pour présent, R pour retard, A pour
> absent, E pour une journée en cours. »

Montrez les **derniers jours, marqués « ? »** (ceux qui suivent le dernier import ; le jour même est marqué E) :

> « Regardez ces derniers jours : un point d'interrogation. Les pointages n'ont pas encore été importés, donc
> l'application ne conclut pas à une absence. **Un jour sans pointage importé n'est jamais compté
> en absence.** »

Filtres et exports :

> « On filtre par période, par unité, ou par nom. Et en un clic, un export Excel ou PDF. »

(Cliquez une cellule **A** : « Un clic sur une journée donne le détail. »)

**Geste** : *Justificatifs d'absence*, cliquez **Accepter** sur une ligne.

> « Quand un employé justifie une absence, un certificat médical par exemple, le service du personnel l'accepte
> ou la refuse, et le rapport est corrigé. »

**Geste** : *Import pointeuse → Importer un fichier*, choisissez le CSV, cliquez **Importer**.

> « Une fois par semaine, on importe le fichier de la pointeuse. Je charge celui de ces deux jours. »

Quand le résultat s'affiche : « [lire le nombre] pointages créés, aucune erreur. » Retournez au rapport : les « ? » sont
devenus P et R.

> « Le rapport est à jour. Le format du fichier est celui que nous avons défini : pour le faire coïncider avec
> l'export exact de votre pointeuse, il me faut un échantillon. C'est l'une des prochaines étapes. »

(Ne dites ni « provisoire » ni « bug » : c'est une *prochaine étape*.)

**Transition** : « La présence alimente aussi la paie. »

## 8. La paie (5 minutes)

**Gestes** : fenêtre C (paie), *Paie → Génération de la paie*.

> « Chaque mois, l'application prépare un brouillon par employé, à partir de son contrat : le salaire de base,
> les cotisations, l'impôt, le net à payer. Les brouillons de novembre sont prêts. »

Tapez une prime pour une ligne, puis **Tab** :

> « Je peux ajuster une prime : le net est recalculé aussitôt. »

**Transition** : « Mais **celui qui prépare ne valide pas.** »

Fenêtre A (DG), *Paie → Génération de la paie*, cliquez **Valider** sur **une seule ligne** (pas « Valider toutes… »).

> « Le directeur général valide. La fiche est figée : on ne peut plus la modifier. »

*Historique de la paie* → icône de téléchargement d'un bulletin (PDF) :

> « Le bulletin en PDF, l'historique, la masse salariale. »

**La phrase d'honnêteté (indispensable, avant la question)** :

> « Les taux de cotisations et le barème de l'impôt sont en place, mais un comptable doit les confirmer avant tout
> versement réel. Pour l'instant, la paie reste sur Sage Paie ; l'application prépare les variables du mois,
> absences, retards, congés sans solde, que l'on voit ici sur le tableau de bord. »

## 9. Les droits (2 minutes)

**Gestes** : dans la fenêtre C, déconnectez la paie, connectez-vous en **admin** (`admin@demo.test`), *Comptes
utilisateurs*.

> « Les comptes. Chacun a un profil : directeur général, service du personnel, paie, administrateur. **Chacun voit
> ce que ses droits permettent.** Le badge “Manager” vient de l'organigramme : c'est le responsable d'une unité,
> qui voit son équipe et personne d'autre. »

(Si le temps manque, sautez *Paramètres* ; sinon : « Ici, l'en-tête des documents, les jours fériés, l'heure de
début du travail. »)

## 10. Retour au diaporama : l'état d'avancement (3 minutes)

*Diapositive 9.*

> « Pour être clair avec vous : **ce qui est prêt, ce qui dépend de vous, et ce qui reste à construire.** Prêt :
> les dossiers, les contrats, les congés, la présence, les tableaux de bord. À confirmer : le format de la
> pointeuse, les taux de paie, le lien avec Sage Paie. À venir : les sauvegardes automatiques, le journal des
> modifications, les notifications, la mise en service. »

*Diapositive 10.*

> « Pour avancer, j'ai besoin de quatre choses : quelques lignes d'un vrai export de la pointeuse, les contrats,
> matricules et dates d'embauche des 132 employés, la validation d'un comptable, et votre choix d'hébergement.
> **Laquelle pouvez-vous nous donner en premier ?** »

*Diapositive 11.* « Je suis à vous pour vos questions. » (Puis taisez-vous : laissez le silence travailler.)

## 11. Questions difficiles : les phrases prêtes

| Question | Réponse |
| --- | --- |
| « Pourquoi pas directement Sage Paie ? » | « Sage Paie reste le bon outil pour la paie. L'application organise ce qui vient avant : contrats, congés, présence. Elle prépare les variables et un brouillon de comparaison. » |
| « Combien ça coûte ? » | « Question légitime. Je préfère vous donner un chiffrage précis plutôt qu'une estimation à chaud : je reviens vers vous par écrit. » |
| « Et la sécurité des données ? » | « Chaque compte a des droits précis : les contrats et les salaires ne sont visibles que de la direction, du service du personnel, de l'administrateur et de la paie pour les bulletins. Les sauvegardes automatiques et le journal des modifications font partie des prochaines étapes. » |
| « C'est prêt quand ? » | « Les modules que vous avez vus sont prêts. La mise en service dépend de quatre points : l'export de la pointeuse, les données à compléter, la validation du comptable et l'hébergement. Dès que nous les avons, nous fixons une date ensemble. » |
| « Si le directeur change ? » | « On change le responsable de la Direction générale dans l'organigramme, et les droits suivent le jour même. » |
| « Les employés peuvent-ils demander leur congé eux-mêmes ? » | « Non, par choix : c'est un outil du service du personnel et de la direction. Le circuit papier est conservé. » |
| « C'est en arabe ? » | « Les documents, comme l'attestation de congé, sont bilingues. L'interface est en français. » |
| « Où sont nos données ? » | « Aujourd'hui sur cet ordinateur. L'hébergement définitif est à décider ensemble. » |

## 12. Si ça se passe mal

| Situation | Phrase | Geste |
| --- | --- | --- |
| Un blanc | « Laissez-moi vous le montrer. » | Cliquez, puis nommez ce qui apparaît. |
| Page lente | « Le document se prépare. » | Silence, puis : « Voilà. » |
| Erreur à l'écran | « Je passe à la capture : voici ce que l'écran montre. » | Ouvrez `~/demo-anefip/captures/`. |
| Question que vous ne savez pas | « Bonne question, je ne veux pas vous répondre à moitié. Je note, et je vous réponds par écrit demain. » | Notez-la à la vue de tous. |
| On vous interrompt | « Je termine cette étape et je reviens exactement sur ce point. » | Finissez la phrase en cours. |
| Vous perdez le fil | « Où en étions-nous : » puis nommez l'écran où vous êtes. | Regardez le menu de gauche : il dit où vous êtes. |
| Il reste dix minutes | « Je vous propose de garder les droits pour la fin. » | Sautez 5 et 9 ; gardez 4, 6, 7, 8, 10. |

## 13. Les chiffres de la démonstration (à relire sur l'écran le matin)

Relevés le 16 novembre ; les trois derniers peuvent varier d'un point si vous remettez les données à neuf un autre jour.

- 37 employés, répartis dans 20 unités (stable).
- 2 attestations à signer, 1 demande à établir, 2 justificatifs à décider (stables).
- 36 brouillons de paie pour novembre, masse salariale d'environ 9,5 millions de FD (stables).
- Un contrat qui se termine dans le mois (Ladan Saïd Yonis) et un employé sans contrat (Sagal Abdirazak Houssein).
- Présence de la semaine : environ 98 % ; une semaine rouge (88 %) parmi les huit.
- Import : environ 67 pointages créés.
- Dans la vraie base : 132 employés.
