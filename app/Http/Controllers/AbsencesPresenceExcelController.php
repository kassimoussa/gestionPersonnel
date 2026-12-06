<?php

namespace App\Http\Controllers;

use App\Enums\StatutPresence;
use App\Http\Requests\RapportPresenceRequest;
use App\Models\Employe;
use App\Services\Documents\EcritureClasseurXlsx;
use App\Services\Pointages\RapportPresence;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

/**
 * Export Excel des absences, pensé pour un état mensuel : une ligne par employé qui a été absent, avec ses
 * jours d'absence non justifiée et justifiée, sur la période du rapport de présence (le plus souvent un mois,
 * avec « Mois précédent »), les mêmes filtres et le même périmètre que la page. Les jours sans pointage
 * importé ne sont pas des absences : la feuille de synthèse les rappelle.
 */
class AbsencesPresenceExcelController extends Controller
{
    private const TYPE_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __invoke(RapportPresenceRequest $requete, RapportPresence $rapportPresence): Response
    {
        $resultat = $requete->rapport($rapportPresence);
        $absents = $this->absentsParEmploye($resultat['lignes']);
        $mois = $requete->moisComplet();

        $classeur = (new EcritureClasseurXlsx($this->styles()))
            ->feuille('Absences', $this->grille($absents, $requete), [14, 28, 28, 24, 14, 14, 10, 40, 40], lignesFigees: 1, colonnesFigees: 2)
            ->feuille('Synthèse', $this->synthese($requete, $absents, $resultat['joursSansDonnees']), [38, 50]);

        return response($classeur->contenu(), 200, [
            'Content-Type' => self::TYPE_XLSX,
            'Content-Disposition' => sprintf(
                'attachment; filename="absences-%s.xlsx"',
                $mois?->format('Y-m') ?? $requete->debut()->toDateString().'-'.$requete->fin()->toDateString(),
            ),
        ]);
    }

    /**
     * Les employés qui ont au moins un jour d'absence, dans l'ordre du rapport, avec leurs jours.
     *
     * @param  array<int, array<string, mixed>>  $lignes
     * @return list<array{employe: Employe, nonJustifiees: list<CarbonImmutable>, justifiees: list<CarbonImmutable>}>
     */
    private function absentsParEmploye(array $lignes): array
    {
        $absents = [];

        foreach ($lignes as $ligne) {
            $nonJustifiees = $this->jours($ligne['jours'], StatutPresence::Absence);
            $justifiees = $this->jours($ligne['jours'], StatutPresence::AbsenceJustifiee);

            if ($nonJustifiees !== [] || $justifiees !== []) {
                $absents[] = ['employe' => $ligne['employe'], 'nonJustifiees' => $nonJustifiees, 'justifiees' => $justifiees];
            }
        }

        return $absents;
    }

    /**
     * Les jours d'une ligne du rapport qui portent ce statut, du premier au dernier.
     *
     * @param  array<string, array{statut: StatutPresence}>  $jours
     * @return list<CarbonImmutable>
     */
    private function jours(array $jours, StatutPresence $statut): array
    {
        $dates = array_keys(array_filter($jours, fn (array $cellule) => $cellule['statut'] === $statut));

        return array_map(fn (string $date) => CarbonImmutable::createFromFormat('!Y-m-d', $date), $dates);
    }

    /**
     * Styles du classeur : l'en-tête, le texte, les totaux et une couleur par nature d'absence (celles du rapport).
     *
     * @return array<string, array<string, mixed>>
     */
    private function styles(): array
    {
        $styles = [
            'entete' => ['gras' => true, 'fond' => 'F3F4F6', 'centre' => true, 'bordure' => true],
            'texte' => ['bordure' => true],
            'total' => ['centre' => true, 'bordure' => true],
            'gras' => ['gras' => true],
        ];

        foreach ([StatutPresence::Absence, StatutPresence::AbsenceJustifiee] as $statut) {
            $couleurs = $statut->couleursPdf();
            $styles['statut_'.$statut->value] = ['gras' => true, 'texte' => ltrim($couleurs['texte'], '#'), 'fond' => ltrim($couleurs['fond'], '#'), 'centre' => true, 'bordure' => true];
        }

        return $styles;
    }

    /**
     * @param  list<array{employe: Employe, nonJustifiees: list<CarbonImmutable>, justifiees: list<CarbonImmutable>}>  $absents
     * @return array<int, array<int, mixed>>
     */
    private function grille(array $absents, RapportPresenceRequest $requete): array
    {
        // L'année ne se répète dans chaque date que si la période en change.
        $format = $requete->debut()->year === $requete->fin()->year ? 'd/m' : 'd/m/Y';
        $dates = fn (array $jours) => implode(', ', array_map(fn (CarbonImmutable $jour) => $jour->format($format), $jours));

        $rangees = [array_map(
            fn (string $titre) => ['valeur' => $titre, 'style' => 'entete'],
            ['Matricule', 'Employé', 'Département', 'Antenne', 'Absences non justifiées', 'Absences justifiées', 'Total', 'Dates non justifiées', 'Dates justifiées'],
        )];

        foreach ($absents as $absent) {
            $employe = $absent['employe'];
            $nonJustifiees = count($absent['nonJustifiees']);
            $justifiees = count($absent['justifiees']);

            $rangees[] = [
                ['valeur' => $employe->matricule, 'style' => 'texte'],
                ['valeur' => $employe->nomComplet(), 'style' => 'texte'],
                ['valeur' => $employe->departement?->nom ?? 'Sans département', 'style' => 'texte'],
                ['valeur' => $employe->antenne?->nom ?? 'Sans antenne', 'style' => 'texte'],
                ['valeur' => $nonJustifiees, 'style' => $nonJustifiees > 0 ? 'statut_'.StatutPresence::Absence->value : 'total'],
                ['valeur' => $justifiees, 'style' => $justifiees > 0 ? 'statut_'.StatutPresence::AbsenceJustifiee->value : 'total'],
                ['valeur' => $nonJustifiees + $justifiees, 'style' => 'total'],
                ['valeur' => $dates($absent['nonJustifiees']), 'style' => 'texte'],
                ['valeur' => $dates($absent['justifiees']), 'style' => 'texte'],
            ];
        }

        return $rangees;
    }

    /**
     * @param  list<array{employe: Employe, nonJustifiees: list<CarbonImmutable>, justifiees: list<CarbonImmutable>}>  $absents
     * @param  CarbonImmutable[]  $joursSansDonnees
     * @return array<int, array<int, mixed>>
     */
    private function synthese(RapportPresenceRequest $requete, array $absents, array $joursSansDonnees): array
    {
        $mois = $requete->moisComplet();

        $rangees = [
            [['valeur' => $mois === null ? 'Absences de la période' : 'Absences — '.$mois->locale('fr')->isoFormat('MMMM YYYY'), 'style' => 'gras']],
            ['Période', sprintf('du %s au %s', $requete->debut()->format('d/m/Y'), $requete->fin()->format('d/m/Y'))],
            ['Périmètre', $requete->libellePerimetre()],
        ];

        if ($requete->libelleAntenne() !== null) {
            $rangees[] = ['Antenne', $requete->libelleAntenne()];
        }

        if ($requete->recherche() !== '') {
            $rangees[] = ['Recherche', $requete->recherche()];
        }

        $rangees = [
            ...$rangees,
            ['Édité le', now()->format('d/m/Y')],
            ['Édité par', $requete->user()->name],
            [],
            ['Absences non justifiées (jours)', array_sum(array_map(fn (array $absent) => count($absent['nonJustifiees']), $absents))],
            ['Absences justifiées (jours)', array_sum(array_map(fn (array $absent) => count($absent['justifiees']), $absents))],
            ['Employés concernés', count($absents)],
        ];

        if ($joursSansDonnees !== []) {
            $rangees[] = [];
            $rangees[] = [['valeur' => 'Jours sans pointage importé', 'style' => 'gras']];
            $rangees[] = ['Ces jours ne sont pas comptés en absence', collect($joursSansDonnees)->map(fn ($jour) => $jour->format('d/m/Y'))->join(', ')];
        }

        return $rangees;
    }
}
