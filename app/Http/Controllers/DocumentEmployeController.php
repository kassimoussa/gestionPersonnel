<?php

namespace App\Http\Controllers;

use App\Models\DocumentEmploye;
use App\Services\Documents\ReponseDePiece;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pièce du dossier d'un employé. Les fichiers vivent sur le disque privé et ne
 * sortent que par ici, après contrôle des droits : ouverte dans le navigateur (PDF, image) ou téléchargée.
 */
class DocumentEmployeController extends Controller
{
    public function __invoke(DocumentEmploye $document, Request $requete, ReponseDePiece $reponse): StreamedResponse
    {
        Gate::authorize('telecharger', $document);

        abort_unless($document->existeSurLeDisque(), 404, 'Le fichier de ce document est introuvable.');

        return $reponse->servir(DocumentEmploye::DISQUE, $document->fichier_path, $document->fichier_nom, $requete);
    }
}
