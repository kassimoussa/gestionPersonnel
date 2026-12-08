<?php

namespace App\Http\Controllers;

use App\Http\Requests\SoldesCongesRequest;
use App\Models\Employe;
use App\Services\Conges\SoldesDeConges;
use App\Services\Documents\EcritureClasseurXlsx;
use Illuminate\Http\Response;

/**
 * Export Excel de la liste des employés avec leur solde de congé annuel de l'année en cours : une ligne par
 * employé, avec les filtres de la liste et dans le périmètre de l'utilisateur. La seconde feuille rappelle la
 * date des soldes et le sens de chaque colonne.
 */
class SoldesCongesExcelController extends Controller
{
    private const TYPE_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __invoke(SoldesCongesRequest $requete, SoldesDeConges $soldesDeConges): Response
    {
        $annee = now()->year;

        $employes = $requete->user()->employesSupervises()
            ->with(['departement', 'antenne'])
            ->filtresDeListe($requete->recherche(), $requete->statut(), $requete->antenne())
            ->orderBy('prenom')
            ->orderBy('nom')
            ->get();

        $soldes = $soldesDeConges->pourEmployes($employes, $annee);

        $classeur = (new EcritureClasseurXlsx($this->styles()))
            ->feuille('Soldes de congé', $this->grille($employes->all(), $soldes, $annee), [14, 28, 28, 24, 10, 10, 12, 12, 14, 12, 14], lignesFigees: 1, colonnesFigees: 2)
            ->feuille('Informations', $this->informations($requete, $employes->count(), $annee), [18, 90]);

        return response($classeur->contenu(), 200, [
            'Content-Type' => self::TYPE_XLSX,
            'Content-Disposition' => sprintf('attachment; filename="soldes-conges-%s.xlsx"', now()->toDateString()),
        ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function styles(): array
    {
        return [
            'entete' => ['gras' => true, 'fond' => 'F3F4F6', 'centre' => true, 'bordure' => true],
            'texte' => ['bordure' => true],
            'nombre' => ['centre' => true, 'bordure' => true],
            'disponible' => ['gras' => true, 'centre' => true, 'bordure' => true],
            'negatif' => ['gras' => true, 'texte' => 'B42318', 'fond' => 'FEE4E2', 'centre' => true, 'bordure' => true],
            'gras' => ['gras' => true],
        ];
    }

    /**
     * @param  array<int, Employe>  $employes
     * @param  array<int, array{reporte: float, acquis: float, approuves: float, restant: float, enAttente: float, disponible: float}>  $soldes
     * @return array<int, array<int, mixed>>
     */
    private function grille(array $employes, array $soldes, int $annee): array
    {
        $rangees = [array_map(
            fn (string $titre) => ['valeur' => $titre, 'style' => 'entete'],
            ['Matricule', 'Employé', 'Département', 'Antenne', 'Statut', 'Report', "Acquis {$annee}", "Pris {$annee}", 'Solde restant', 'En attente', 'Disponible'],
        )];

        foreach ($employes as $employe) {
            $solde = $soldes[$employe->id];

            $rangees[] = [
                ['valeur' => $employe->matricule, 'style' => 'texte'],
                ['valeur' => $employe->nomComplet(), 'style' => 'texte'],
                ['valeur' => $employe->departement?->nom ?? 'Sans département', 'style' => 'texte'],
                ['valeur' => $employe->antenne?->nom ?? 'Sans antenne', 'style' => 'texte'],
                ['valeur' => $employe->actif ? 'Actif' : 'Inactif', 'style' => 'texte'],
                ['valeur' => $solde['reporte'], 'style' => 'nombre'],
                ['valeur' => $solde['acquis'], 'style' => 'nombre'],
                ['valeur' => $solde['approuves'], 'style' => 'nombre'],
                ['valeur' => $solde['restant'], 'style' => 'nombre'],
                ['valeur' => $solde['enAttente'], 'style' => 'nombre'],
                // Un solde négatif (plus de congés pris ou demandés que de droits) ressort en rouge.
                ['valeur' => $solde['disponible'], 'style' => $solde['disponible'] < 0 ? 'negatif' : 'disponible'],
            ];
        }

        return $rangees;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function informations(SoldesCongesRequest $requete, int $nombreDEmployes, int $annee): array
    {
        $rangees = [
            [['valeur' => "Soldes de congé annuel — {$annee}", 'style' => 'gras']],
            ['Soldes arrêtés', 'au '.now()->format('d/m/Y')],
            ['Employés', $nombreDEmployes],
        ];

        if ($requete->recherche() !== '') {
            $rangees[] = ['Recherche', $requete->recherche()];
        }

        if ($requete->statut() !== 'tous') {
            $rangees[] = ['Statut', $requete->statut() === 'actifs' ? 'Employés actifs' : 'Employés inactifs'];
        }

        if ($requete->libelleAntenne() !== null) {
            $rangees[] = ['Antenne', $requete->libelleAntenne()];
        }

        return [
            ...$rangees,
            ['Édité par', $requete->user()->name],
            [],
            [['valeur' => 'Lecture des colonnes', 'style' => 'gras']],
            ['Report', "Jours des années précédentes non pris, reportés sur {$annee}."],
            ["Acquis {$annee}", "Jours de congé annuel crédités au titre de {$annee}."],
            ["Pris {$annee}", "Congés annuels actés (attestation signée) commençant en {$annee}."],
            ['Solde restant', "Report + acquis {$annee} − pris : le solde de l'employé."],
            ['En attente', "Jours des demandes dont l'attestation reste à signer : ils réservent le solde sans le consommer."],
            ['Disponible', 'Solde restant − en attente : ce que l\'employé peut encore demander.'],
        ];
    }
}
