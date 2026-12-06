<?php

namespace App\Http\Controllers;

use App\Models\JustificatifAbsence;
use App\Services\Documents\ReponseDePiece;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pièce jointe d'une justification d'absence (certificat médical, convocation...).
 * Elle n'est pas publique : elle est servie ici, après contrôle des droits.
 */
class PieceJustificativeController extends Controller
{
    public function __invoke(JustificatifAbsence $justificatif, Request $requete, ReponseDePiece $reponse): StreamedResponse
    {
        Gate::authorize('voirLaPiece', $justificatif);

        abort_unless(
            $justificatif->fichier_path !== null
                && Storage::disk(JustificatifAbsence::DISQUE)->exists($justificatif->fichier_path),
            404,
            'Aucune pièce jointe à cette justification.',
        );

        return $reponse->servir(
            JustificatifAbsence::DISQUE,
            $justificatif->fichier_path,
            $justificatif->nomDeLaPiece(),
            $requete,
        );
    }
}
