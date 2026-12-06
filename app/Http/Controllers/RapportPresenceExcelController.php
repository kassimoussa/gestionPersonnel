<?php

namespace App\Http\Controllers;

use App\Enums\StatutPresence;
use App\Http\Requests\RapportPresenceRequest;
use App\Models\ParametresApplication;
use App\Services\Documents\EcritureClasseurXlsx;
use App\Services\Pointages\RapportPresence;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

/**
 * Export Excel du rapport de présence : les mêmes filtres et le même périmètre que la page. La première
 * feuille donne une ligne par employé et une colonne par jour, quelle que soit la longueur de la période ;
 * la seconde, la synthèse et la légende.
 */
class RapportPresenceExcelController extends Controller
{
    private const TYPE_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __invoke(RapportPresenceRequest $requete, RapportPresence $rapportPresence): Response
    {
        $resultat = $requete->rapport($rapportPresence);
        $parametres = ParametresApplication::courants();

        $classeur = (new EcritureClasseurXlsx($this->styles()))
            ->feuille(
                'Rapport',
                $this->grille($requete, $resultat['lignes'], $parametres->joursWeekend(), $resultat['synthese']['mises_a_pied'] > 0),
                [28, 26, 24, ...array_fill(0, count($requete->jours()), 6), 11, 9, 9, 11, 9, 11],
                lignesFigees: 1,
                colonnesFigees: 2,
            )
            ->feuille('Synthèse', $this->synthese($requete, $resultat), [34, 46], lignesFigees: 0);

        return response($classeur->contenu(), 200, [
            'Content-Type' => self::TYPE_XLSX,
            'Content-Disposition' => sprintf('attachment; filename="rapport-presence-%s-%s.xlsx"', $requete->debut()->toDateString(), $requete->fin()->toDateString()),
        ]);
    }

    /**
     * Styles du classeur : l'en-tête, le texte, les totaux, un style par statut de présence (les couleurs
     * de l'export PDF) et les colonnes de weekend.
     *
     * @return array<string, array<string, mixed>>
     */
    private function styles(): array
    {
        $styles = [
            'entete' => ['gras' => true, 'fond' => 'F3F4F6', 'centre' => true, 'bordure' => true],
            'entete_weekend' => ['gras' => true, 'fond' => 'E5E7EB', 'texte' => '6B7280', 'centre' => true, 'bordure' => true],
            'texte' => ['bordure' => true],
            'total' => ['centre' => true, 'bordure' => true],
            'gras' => ['gras' => true],
        ];

        foreach (StatutPresence::cases() as $statut) {
            $couleurs = $statut->couleursPdf();
            $styles['statut_'.$statut->value] = ['gras' => true, 'texte' => ltrim($couleurs['texte'], '#'), 'fond' => ltrim($couleurs['fond'], '#'), 'centre' => true, 'bordure' => true];
        }

        return $styles;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lignes
     * @param  int[]  $weekend
     * @return array<int, array<int, mixed>>
     */
    private function grille(RapportPresenceRequest $requete, array $lignes, array $weekend, bool $avecMisesAPied): array
    {
        $jours = $requete->jours();

        $entete = [
            ['valeur' => 'Employé', 'style' => 'entete'],
            ['valeur' => 'Département', 'style' => 'entete'],
            ['valeur' => 'Antenne', 'style' => 'entete'],
            ...array_map(
                fn ($jour) => ['valeur' => $jour->format('d/m'), 'style' => in_array($jour->dayOfWeekIso, $weekend, true) ? 'entete_weekend' : 'entete'],
                $jours,
            ),
            ...array_map(fn (string $titre) => ['valeur' => $titre, 'style' => 'entete'], ['Présences', 'Retards', 'Absences', 'Absences justifiées', 'Congés', 'Mises à pied']),
        ];

        $rangees = [$entete];

        foreach ($lignes as $ligne) {
            $totaux = $ligne['totaux'];

            $rangees[] = [
                ['valeur' => $ligne['employe']->nomComplet(), 'style' => 'texte'],
                ['valeur' => $ligne['employe']->departement?->nom ?? 'Sans département', 'style' => 'texte'],
                ['valeur' => $ligne['employe']->antenne?->nom ?? 'Sans antenne', 'style' => 'texte'],
                ...array_map(function (array $cellule) {
                    $statut = $cellule['statut'];
                    // Weekend et jours fériés : une cellule grisée, sans lettre répétée sur chaque ligne.
                    $lettre = in_array($statut, [StatutPresence::Weekend, StatutPresence::Ferie], true) ? null : $statut->abreviation();

                    return ['valeur' => $lettre, 'style' => 'statut_'.$statut->value];
                }, array_values($ligne['jours'])),
                ...array_map(fn (int $valeur) => ['valeur' => $valeur, 'style' => 'total'], [
                    $totaux['present'] + $totaux['retard'],
                    $totaux['retard'],
                    $totaux['absence'],
                    $totaux['absence_justifiee'],
                    $totaux['conge'],
                    $totaux['mise_a_pied'],
                ]),
            ];
        }

        return $rangees;
    }

    /**
     * @param  array{synthese: array<string, mixed>, joursSansDonnees: CarbonImmutable[]}  $resultat
     * @return array<int, array<int, mixed>>
     */
    private function synthese(RapportPresenceRequest $requete, array $resultat): array
    {
        $synthese = $resultat['synthese'];

        $rangees = [
            [['valeur' => 'Rapport de présence', 'style' => 'gras']],
            ['Période', sprintf('du %s au %s', $requete->debut()->format('d/m/Y'), $requete->fin()->format('d/m/Y'))],
            ['Périmètre', $requete->libellePerimetre()],
        ];

        if ($requete->libelleAntenne() !== null) {
            $rangees[] = ['Antenne', $requete->libelleAntenne()];
        }

        if ($requete->recherche() !== '') {
            $rangees[] = ['Recherche', $requete->recherche()];
        }

        if ($requete->seulementAnomalies()) {
            $rangees[] = ['Sélection', 'Seulement les employés avec des retards ou absences'];
        }

        $rangees = [
            ...$rangees,
            ['Édité le', now()->format('d/m/Y')],
            ['Édité par', $requete->user()->name],
            [],
            [['valeur' => 'Synthèse du périmètre', 'style' => 'gras']],
            ['Taux de présence (%)', $synthese['taux_presence'] ?? '—'],
            ['Jours de présence', $synthese['jours_presence']],
            ['Jours attendus', $synthese['jours_attendus']],
            ['Employés', $synthese['employes']],
            ['Retards', $synthese['retards']],
            ['Absences non justifiées', $synthese['absences']],
            ['Absences justifiées', $synthese['absences_justifiees']],
            ['Congés (jours)', $synthese['conges']],
            ['Mises à pied (jours)', $synthese['mises_a_pied']],
        ];

        if ($resultat['joursSansDonnees'] !== []) {
            $rangees[] = [];
            $rangees[] = [['valeur' => 'Jours sans pointage importé', 'style' => 'gras']];
            $rangees[] = ['Ces jours ne sont pas comptés en absence', collect($resultat['joursSansDonnees'])->map(fn ($jour) => $jour->format('d/m/Y'))->join(', ')];
        }

        $rangees[] = [];
        $rangees[] = [['valeur' => 'Légende', 'style' => 'gras']];

        foreach (StatutPresence::cases() as $statut) {
            $rangees[] = [['valeur' => $statut->abreviation(), 'style' => 'statut_'.$statut->value], $statut->libelle()];
        }

        return $rangees;
    }
}
