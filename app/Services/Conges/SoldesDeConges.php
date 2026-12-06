<?php

namespace App\Services\Conges;

use App\Enums\StatutConge;
use App\Enums\TypeConge;
use App\Models\Conge;
use App\Models\Employe;
use App\Models\SoldeCongeAnnuel;
use Illuminate\Support\Collection;

/**
 * Le solde de congé annuel de plusieurs employés en une fois : deux lectures de la base, quel que soit
 * l'effectif, là où les méthodes de l'employé en font plusieurs chacune. Les règles sont celles d'Employe :
 * les congés non pris se reportent d'une année sur l'autre, seuls les congés annuels actés consomment le
 * solde, et les demandes encore dans le circuit le réservent sans le consommer.
 */
class SoldesDeConges
{
    /**
     * @param  Collection<int, Employe>  $employes
     * @return array<int, array{reporte: float, acquis: float, approuves: float, restant: float, enAttente: float, disponible: float}>
     */
    public function pourEmployes(Collection $employes, int $annee): array
    {
        $identifiants = $employes->pluck('id')->all();

        $acquis = SoldeCongeAnnuel::query()
            ->whereIn('employe_id', $identifiants)
            ->where('annee', '<=', $annee)
            ->get(['employe_id', 'annee', 'jours_acquis'])
            ->groupBy('employe_id');

        $conges = Conge::query()
            ->where('type', TypeConge::CongeAnnuel)
            ->whereIn('employe_id', $identifiants)
            ->whereIn('statut', [StatutConge::Acte, ...StatutConge::enCours()])
            ->whereYear('date_debut', '<=', $annee)
            ->get(['employe_id', 'statut', 'date_debut', 'nombre_jours'])
            ->groupBy('employe_id');

        $soldes = [];

        foreach ($identifiants as $identifiant) {
            $creditees = $acquis->get($identifiant, collect());
            $demandes = $conges->get($identifiant, collect());

            $acquisJusqua = fn (int $derniereAnnee): float => (float) $creditees->where('annee', '<=', $derniereAnnee)->sum('jours_acquis');
            $actesJusqua = fn (int $derniereAnnee): float => (float) $demandes
                ->filter(fn (Conge $conge) => $conge->statut === StatutConge::Acte && $conge->date_debut->year <= $derniereAnnee)
                ->sum('nombre_jours');

            $restant = round($acquisJusqua($annee) - $actesJusqua($annee), 2);
            $enAttente = (float) $demandes->filter(fn (Conge $conge) => $conge->statut->estEnCours())->sum('nombre_jours');

            $soldes[$identifiant] = [
                'reporte' => round($acquisJusqua($annee - 1) - $actesJusqua($annee - 1), 2),
                'acquis' => (float) $creditees->where('annee', $annee)->sum('jours_acquis'),
                'approuves' => round($actesJusqua($annee) - $actesJusqua($annee - 1), 2),
                'restant' => $restant,
                'enAttente' => $enAttente,
                'disponible' => round($restant - $enAttente, 2),
            ];
        }

        return $soldes;
    }
}
