<?php

namespace App\Http\Controllers;

use App\Enums\StatutConge;
use App\Enums\TypeConge;
use App\Models\Conge;
use App\Models\ParametresApplication;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Récapitulatif des congés d'un employé, joint à l'attestation présentée à la
 * signature du directeur général : son solde de congé restant et les congés
 * annuels qu'il a pris dans l'année de la demande.
 */
class RecapitulatifCongesPdfController extends Controller
{
    public function __invoke(Conge $conge): Response
    {
        Gate::authorize('telechargerLesDocuments', $conge);

        $conge->load(['employe.departement']);
        $employe = $conge->employe;
        $annee = $conge->date_debut->year;

        $pdf = Pdf::loadView('conges.recapitulatif', [
            'conge' => $conge,
            'employe' => $employe,
            'annee' => $annee,
            'parametres' => ParametresApplication::courants(),
            'soldeRestant' => $employe?->soldeCongeRestant($annee) ?? 0.0,
            'congesPris' => $employe
                ? $employe->conges()
                    ->where('type', TypeConge::CongeAnnuel)
                    ->where('statut', StatutConge::Acte)
                    ->whereYear('date_debut', $annee)
                    ->orderBy('date_debut')
                    ->get()
                : collect(),
            'totalPris' => $employe?->joursCongeAnnuelApprouves($annee) ?? 0.0,
            'genereLe' => now(),
        ])->setPaper('a4', 'portrait');

        $nomFichier = sprintf(
            'recapitulatif-conges-%s.pdf',
            Str::slug($employe?->nomComplet() ?? 'employe'),
        );

        return $pdf->download($nomFichier);
    }
}
