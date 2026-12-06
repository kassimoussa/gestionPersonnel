<?php

namespace App\Http\Controllers;

use App\Enums\StatutPresence;
use App\Http\Requests\RapportPresenceRequest;
use App\Models\ParametresApplication;
use App\Services\Pointages\RapportPresence;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Export PDF du rapport de présence : les mêmes filtres et le même périmètre que la page, en A4
 * paysage. La grille jour par jour est imprimée tant qu'elle tient sur la page et reste légère
 * pour le moteur PDF ; sinon, les totaux seuls.
 */
class RapportPresencePdfController extends Controller
{
    /** Au-delà, la grille jour par jour ne tient plus sur la largeur d'une page. */
    private const JOURS_GRILLE_MAXIMUM = 31;

    /** Employés × jours : chaque cellule pèse environ 50 Ko dans le moteur PDF, la grille est bornée. */
    private const CELLULES_GRILLE_MAXIMUM = 8000;

    public function __invoke(RapportPresenceRequest $requete, RapportPresence $rapportPresence): Response
    {
        // Le moteur PDF construit tout le document en mémoire : on relève la limite de cet export seul.
        ini_set('memory_limit', '512M');
        set_time_limit(120);

        $resultat = $requete->rapport($rapportPresence);
        $jours = $requete->jours();

        $pdf = Pdf::loadView('presence.rapport-pdf', [
            'parametres' => ParametresApplication::courants(),
            'debut' => $requete->debut(),
            'fin' => $requete->fin(),
            'jours' => $jours,
            'avecGrille' => count($jours) <= self::JOURS_GRILLE_MAXIMUM
                && count($resultat['lignes']) * count($jours) <= self::CELLULES_GRILLE_MAXIMUM,
            'lignes' => $resultat['lignes'],
            'synthese' => $resultat['synthese'],
            'avecMisesAPied' => $resultat['synthese']['mises_a_pied'] > 0,
            'joursSansDonnees' => $resultat['joursSansDonnees'],
            'perimetre' => $requete->libellePerimetre(),
            'antenne' => $requete->libelleAntenne(),
            'recherche' => $requete->recherche(),
            'seulementAnomalies' => $requete->seulementAnomalies(),
            'statuts' => StatutPresence::cases(),
            'genereLe' => now(),
            'genereePar' => $requete->user()->name,
        ])->setPaper('a4', 'landscape');

        return $pdf->download(sprintf('rapport-presence-%s-%s.pdf', $requete->debut()->toDateString(), $requete->fin()->toDateString()));
    }
}
