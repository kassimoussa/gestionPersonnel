<?php

namespace App\Enums;

/**
 * Catalogue des droits attribués compte par compte par l'administrateur, dans « Comptes utilisateurs ».
 * Chaque module a ses droits propres : voir, créer, modifier, désactiver… ne vont pas ensemble. L'administrateur
 * les possède tous d'office, le directeur général tous ceux des modules de gestion, et les positions déduites de
 * l'organigramme (manager) ajoutent les leurs par-dessus.
 */
enum Droit: string
{
    case PersonnelConsulter = 'personnel.consulter';
    case PersonnelFiche = 'personnel.fiche';
    case PersonnelCreer = 'personnel.creer';
    case PersonnelModifier = 'personnel.modifier';
    case PersonnelDesactiver = 'personnel.desactiver';
    case PersonnelSupprimer = 'personnel.supprimer';
    case PersonnelAttestationTravail = 'personnel.attestation-travail';
    case PersonnelDonneesSensibles = 'personnel.donnees-sensibles';
    case PersonnelPieces = 'personnel.pieces';
    case PersonnelDiscipline = 'personnel.discipline';
    case AntennesGerer = 'antennes.gerer';

    case ContratsConsulter = 'contrats.consulter';
    case ContratsCreer = 'contrats.creer';
    case ContratsModifier = 'contrats.modifier';
    case ContratsSupprimer = 'contrats.supprimer';

    case CongesConsulter = 'conges.consulter';
    case CongesSaisirPourAutrui = 'conges.saisir-pour-autrui';
    case CongesAttestation = 'conges.attestation';
    case CongesSolde = 'conges.solde';

    case PresenceConsulter = 'presence.consulter';
    case PresenceSaisir = 'presence.saisir';
    case PresenceJustificatifs = 'presence.justificatifs';
    case PresenceImporter = 'presence.importer';

    case PaieConsulter = 'paie.consulter';
    case PaiePreparer = 'paie.preparer';
    case PaieValider = 'paie.valider';

    case StructureGerer = 'structure.gerer';
    case ComptesGerer = 'comptes.gerer';
    case ParametresGerer = 'parametres.gerer';

    public const GROUPE_PERSONNEL = 'Personnel';

    public const GROUPE_CONTRATS = 'Contrats';

    public const GROUPE_CONGES = 'Congés';

    public const GROUPE_PRESENCE = 'Présence';

    public const GROUPE_PAIE = 'Paie';

    public const GROUPE_ADMINISTRATION = 'Administration';

    public function libelle(): string
    {
        return match ($this) {
            self::PersonnelConsulter => 'Consulter la liste des employés',
            self::PersonnelFiche => "Ouvrir la fiche détaillée d'un employé",
            self::PersonnelCreer => 'Créer une fiche employé',
            self::PersonnelModifier => 'Modifier une fiche employé',
            self::PersonnelDesactiver => 'Désactiver et réactiver un employé',
            self::PersonnelSupprimer => 'Supprimer une fiche employé',
            self::PersonnelAttestationTravail => 'Délivrer une attestation de travail',
            self::PersonnelDonneesSensibles => 'Voir et modifier les données sensibles',
            self::PersonnelPieces => 'Gérer les pièces du dossier',
            self::PersonnelDiscipline => 'Gérer le dossier disciplinaire',
            self::AntennesGerer => 'Gérer les antennes',
            self::ContratsConsulter => 'Consulter les contrats et les salaires',
            self::ContratsCreer => 'Créer un contrat',
            self::ContratsModifier => 'Modifier un contrat',
            self::ContratsSupprimer => 'Supprimer un contrat',
            self::CongesConsulter => 'Consulter les congés et les soldes',
            self::CongesSaisirPourAutrui => 'Saisir une demande de congé pour un employé',
            self::CongesAttestation => 'Conduire le circuit des congés',
            self::CongesSolde => "Corriger le solde de congé d'un employé",
            self::PresenceConsulter => 'Consulter le rapport de présence',
            self::PresenceSaisir => 'Saisir et corriger les pointages',
            self::PresenceJustificatifs => "Gérer les justificatifs d'absence",
            self::PresenceImporter => 'Importer les pointages de la pointeuse',
            self::PaieConsulter => "Consulter l'historique de la paie et les bulletins",
            self::PaiePreparer => 'Préparer les fiches de paie',
            self::PaieValider => 'Valider les fiches de paie',
            self::StructureGerer => 'Modifier la structure des départements',
            self::ComptesGerer => 'Gérer les comptes utilisateurs',
            self::ParametresGerer => "Modifier les paramètres de l'application",
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::PersonnelConsulter => "La liste des employés (nom, matricule, poste, département, antenne, statut), et le choix d'un employé dans les autres écrans. Donne la vue sur tout l'effectif ; sans ce droit, un manager ne voit que son équipe. N'ouvre pas la fiche détaillée.",
            self::PersonnelFiche => 'Identité complète, coordonnées, contact d\'urgence, congés et présence du mois.',
            self::PersonnelCreer => 'Ajouter un employé : le formulaire de création, sans pouvoir modifier une fiche existante.',
            self::PersonnelModifier => "Modifier le dossier d'un employé existant, y compris son compteur de congé.",
            self::PersonnelDesactiver => "Désactiver un employé qui quitte l'agence, ou le réactiver. Il disparaît alors de l'organigramme, de la présence et de la paie, et son compte perd l'accès.",
            self::PersonnelSupprimer => "Supprimer définitivement une fiche, possible seulement si l'employé n'a aucune fiche de paie.",
            self::PersonnelAttestationTravail => "Délivrer, numéroter et télécharger l'attestation de travail d'un employé en poste.",
            self::PersonnelDonneesSensibles => "Pièce d'identité, numéro CNSS, banque et compte bancaire, et contrat sur la fiche.",
            self::PersonnelPieces => 'Consulter, ajouter et retirer les pièces du dossier : contrat signé, diplômes, courriers.',
            self::PersonnelDiscipline => 'Consulter et consigner les sanctions et faits de carrière (avertissement, mise à pied, promotion, mutation…).',
            self::AntennesGerer => 'Créer, modifier, désactiver et supprimer les antennes (lieux de travail).',
            self::ContratsConsulter => 'La liste des contrats : ils portent les salaires servant au calcul de la paie.',
            self::ContratsCreer => 'Enregistrer un nouveau contrat.',
            self::ContratsModifier => 'Modifier un contrat existant, dont le salaire de base.',
            self::ContratsSupprimer => 'Supprimer un contrat.',
            self::CongesConsulter => 'La liste des congés, les soldes et leur export.',
            self::CongesSaisirPourAutrui => "Saisir la demande de congé d'un employé, et retirer une demande ouverte par erreur. Indispensable pour les employés qui n'ont pas de compte utilisateur.",
            self::CongesAttestation => "Établir l'attestation dès la saisie de la demande, enregistrer la signature du directeur général (le congé est alors acté et décompté du solde) ou refuser la demande.",
            self::CongesSolde => "Ajuster à la main le total de jours de congé annuel acquis d'un employé, par exemple pour reprendre un historique papier. Se fait dans le formulaire de l'employé : il faut donc aussi « Modifier une fiche » (ou « Créer une fiche »).",
            self::PresenceConsulter => "Rapport d'assiduité, retards et absences, et ses exports.",
            self::PresenceSaisir => "Ajouter ou corriger un pointage en cas d'oubli de badge.",
            self::PresenceJustificatifs => "Enregistrer le justificatif d'une absence, avec sa pièce, puis l'accepter ou le refuser.",
            self::PresenceImporter => 'Charger le fichier de la pointeuse.',
            self::PaieConsulter => 'Historique des fiches de paie, bulletins PDF et indicateurs de masse salariale.',
            self::PaiePreparer => 'Générer, ajuster et supprimer des brouillons de fiches de paie.',
            self::PaieValider => 'Engage les montants : à réserver à la direction.',
            self::StructureGerer => 'Créer les unités, les rattacher entre elles, nommer les responsables. Seul un administrateur désigne le responsable de la Direction générale (le directeur général).',
            self::ComptesGerer => "Créer un compte et le lier à une fiche employé, modifier ou supprimer les comptes ordinaires. Seul un administrateur attribue les droits et touche aux comptes d'administrateur, de directeur général, de manager ou à droits.",
            self::ParametresGerer => "Identité visuelle, temps de travail, documents. Seul un administrateur choisit l'unité de la Direction générale.",
        };
    }

    public function groupe(): string
    {
        return match ($this) {
            self::PersonnelConsulter, self::PersonnelFiche, self::PersonnelCreer, self::PersonnelModifier,
            self::PersonnelDesactiver, self::PersonnelSupprimer, self::PersonnelAttestationTravail,
            self::PersonnelDonneesSensibles, self::PersonnelPieces, self::PersonnelDiscipline,
            self::AntennesGerer => self::GROUPE_PERSONNEL,
            self::ContratsConsulter, self::ContratsCreer, self::ContratsModifier, self::ContratsSupprimer => self::GROUPE_CONTRATS,
            self::CongesConsulter, self::CongesSaisirPourAutrui, self::CongesAttestation, self::CongesSolde => self::GROUPE_CONGES,
            self::PresenceConsulter, self::PresenceSaisir, self::PresenceJustificatifs, self::PresenceImporter => self::GROUPE_PRESENCE,
            self::PaieConsulter, self::PaiePreparer, self::PaieValider => self::GROUPE_PAIE,
            self::StructureGerer, self::ComptesGerer, self::ParametresGerer => self::GROUPE_ADMINISTRATION,
        };
    }

    /**
     * Les droits qu'un droit suppose : on ne crée pas une fiche sans pouvoir ouvrir la liste des employés, on
     * ne saisit pas un congé sans pouvoir les consulter. Cocher un droit coche aussi ceux-là.
     *
     * Les écrans de présence et de congés choisissent l'employé dans la liste de ceux que l'on voit : ils
     * supposent donc aussi « Consulter la liste des employés ».
     *
     * @return self[]
     */
    public function implique(): array
    {
        return match ($this) {
            self::PersonnelFiche, self::PersonnelCreer, self::PersonnelModifier, self::PersonnelDesactiver,
            self::PersonnelSupprimer, self::PersonnelAttestationTravail, self::PersonnelDonneesSensibles => [self::PersonnelConsulter],
            self::PersonnelPieces, self::PersonnelDiscipline => [self::PersonnelFiche],
            self::ContratsCreer, self::ContratsModifier, self::ContratsSupprimer => [self::ContratsConsulter],
            self::CongesConsulter, self::PresenceConsulter, self::PresenceSaisir, self::PresenceJustificatifs => [self::PersonnelConsulter],
            self::CongesSaisirPourAutrui, self::CongesAttestation, self::CongesSolde => [self::CongesConsulter],
            self::PaiePreparer, self::PaieValider => [self::PaieConsulter],
            default => [],
        };
    }

    /**
     * Ajoute aux droits donnés tous ceux qu'ils supposent, de proche en proche.
     *
     * @param  string[]  $valeurs
     * @return string[]
     */
    public static function completer(array $valeurs): array
    {
        $retenus = array_filter(array_map(fn (string $valeur) => self::tryFrom($valeur), $valeurs));

        for ($pile = array_values($retenus); $pile !== [];) {
            foreach (array_pop($pile)->implique() as $suppose) {
                if (! in_array($suppose, $retenus, true)) {
                    $retenus[] = $suppose;
                    $pile[] = $suppose;
                }
            }
        }

        // Dans l'ordre du catalogue, pour un résultat stable.
        return array_values(array_map(
            fn (self $droit) => $droit->value,
            array_filter(self::cases(), fn (self $droit) => in_array($droit, $retenus, true)),
        ));
    }

    /**
     * Droits rangés par groupe, dans l'ordre d'affichage du formulaire.
     *
     * @return array<string, self[]>
     */
    public static function parGroupe(): array
    {
        $groupes = [];

        foreach (self::cases() as $droit) {
            $groupes[$droit->groupe()][] = $droit;
        }

        return $groupes;
    }

    /** @return string[] */
    public static function valeurs(): array
    {
        return array_column(self::cases(), 'value');
    }
}
