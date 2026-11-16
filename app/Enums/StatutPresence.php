<?php

namespace App\Enums;

/**
 * Statut calculé d'un employé pour un jour donné dans le rapport de présence.
 */
enum StatutPresence: string
{
    case Present = 'present';
    case Retard = 'retard';
    case Conge = 'conge';
    case MiseAPied = 'mise_a_pied';
    case Absence = 'absence';
    case AbsenceJustifiee = 'absence_justifiee';
    case EnCours = 'en_cours';
    case AucuneDonnee = 'aucune_donnee';
    case Weekend = 'weekend';
    case Ferie = 'ferie';
    case NonApplicable = 'non_applicable';

    public function libelle(): string
    {
        return match ($this) {
            self::Present => 'Présent',
            self::Retard => 'Retard',
            self::Conge => 'En congé',
            self::MiseAPied => 'Mise à pied',
            self::Absence => 'Absence non justifiée',
            self::AbsenceJustifiee => 'Absence justifiée',
            self::EnCours => 'En cours (jour courant, pas encore de pointage)',
            self::AucuneDonnee => 'Aucune donnée (aucun pointage importé ce jour-là)',
            self::Weekend => 'Weekend',
            self::Ferie => 'Jour férié',
            self::NonApplicable => 'Hors période (avant embauche ou à venir)',
        };
    }

    public function abreviation(): string
    {
        return match ($this) {
            self::Present => 'P',
            self::Retard => 'R',
            self::Conge => 'C',
            self::MiseAPied => 'M',
            self::Absence => 'A',
            self::AbsenceJustifiee => 'J',
            self::EnCours => 'E',
            self::AucuneDonnee => '?',
            self::Weekend => 'W',
            self::Ferie => 'F',
            self::NonApplicable => '–',
        };
    }

    /**
     * Variante de couleur du système de badges commun (cellule du rapport et légende).
     */
    public function varianteCellule(): string
    {
        return match ($this) {
            self::Present => 'succes',
            self::Retard => 'attention',
            self::Conge => 'info',
            self::MiseAPied => 'danger',
            self::Absence => 'danger',
            self::AbsenceJustifiee => 'attention',
            self::EnCours => 'pointille',
            self::AucuneDonnee => 'neutre',
            self::Weekend => 'neutre',
            self::Ferie => 'info',
            self::NonApplicable => 'vide',
        };
    }

    /**
     * Couleurs de la cellule dans l'export PDF du rapport : le fond et la lettre.
     *
     * @return array{fond: string, texte: string}
     */
    public function couleursPdf(): array
    {
        return match ($this) {
            self::Present => ['fond' => '#D1FADF', 'texte' => '#027A48'],
            self::Retard, self::AbsenceJustifiee => ['fond' => '#FEF0C7', 'texte' => '#B54708'],
            self::Conge => ['fond' => '#D1E9FF', 'texte' => '#175CD3'],
            self::MiseAPied => ['fond' => '#E4D7F5', 'texte' => '#5925DC'],
            self::Absence => ['fond' => '#FEE4E2', 'texte' => '#B42318'],
            self::EnCours, self::NonApplicable => ['fond' => '#FFFFFF', 'texte' => '#98A2B3'],
            self::AucuneDonnee, self::Weekend, self::Ferie => ['fond' => '#F2F4F7', 'texte' => '#667085'],
        };
    }

    /**
     * Statuts additionnés dans les totaux du rapport. « En cours » n'est pas comptabilisé : la
     * journée n'est pas terminée. « Aucune donnée » non plus : aucun pointage de la pointeuse n'a été
     * importé ce jour-là, on ne peut conclure ni à une présence ni à une absence.
     */
    public function estComptabilise(): bool
    {
        return in_array($this, [self::Present, self::Retard, self::Conge, self::MiseAPied, self::Absence, self::AbsenceJustifiee], true);
    }
}
