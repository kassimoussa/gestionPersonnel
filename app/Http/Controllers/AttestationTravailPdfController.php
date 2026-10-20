<?php

namespace App\Http\Controllers;

use App\Models\AttestationTravail;
use App\Models\ParametresApplication;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Attestation de travail déjà délivrée à un employé, présentée à la signature du directeur
 * général. Elle garde le numéro et la date de sa délivrance à chaque téléchargement.
 */
class AttestationTravailPdfController extends Controller
{
    public function __invoke(AttestationTravail $attestation): Response
    {
        Gate::authorize('telecharger', $attestation);

        $attestation->load('employe.departement');

        $pdf = Pdf::loadView('employes.attestation-travail', [
            'attestation' => $attestation,
            'employe' => $attestation->employe,
            'parametres' => ParametresApplication::courants(),
        ])->setPaper('a4', 'portrait');

        return $pdf->download(sprintf('attestation-travail-%s.pdf', Str::slug($attestation->employe->nomComplet())));
    }
}
