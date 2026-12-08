<?php

namespace App\Services\Pointages\Synchronisation;

use App\Enums\TypeEvenementPointeuse;
use App\Models\Employe;
use App\Models\SynchronisationPointeuse;
use App\Services\Pointages\EnregistreurDePassages;
use App\Services\Pointages\ImportateurPointages;
use App\Services\Pointages\LignePointeuse;
use App\Services\Pointages\ResultatLecture;
use Carbon\CarbonImmutable;

/**
 * Relit dans le logiciel de la pointeuse les passages de badge du jour (ou des jours de rattrapage) et les fusionne
 * dans les pointages, chaque minute. La journée entière est relue à chaque fois : la première lecture est l'arrivée
 * et la dernière le départ, ce qui ne dépend pas du sens entrée/sortie que ces machines renseignent mal. La fusion
 * ne retient que les changements réels (voir ImportateurPointages::appliquer()).
 */
class SynchroniseurPointeuse
{
    public function __construct(
        private SourcePointeuse $source,
        private ImportateurPointages $importateur,
        private EnregistreurDePassages $passages,
    ) {}

    /**
     * @param  int  $joursEnArriere  0 : la journée en cours ; 3 : aussi les trois jours précédents (rattrapage de nuit)
     */
    public function synchroniser(int $joursEnArriere = 0): ResultatSynchronisation
    {
        $etat = SynchronisationPointeuse::courante();
        $maintenant = CarbonImmutable::now();

        try {
            $passages = $this->source->pointagesEntre($maintenant->subDays($joursEnArriere)->startOfDay(), $maintenant);
        } catch (ErreurPointeuse $erreur) {
            $etat->enregistrerUnEchec($erreur->getMessage());

            return new ResultatSynchronisation(erreur: $erreur->getMessage());
        }

        $this->passages->enregistrer($passages);

        $matricules = array_values(array_unique(array_map(fn (PointageBrut $passage) => $passage->matricule, $passages)));
        $connus = $matricules === []
            ? []
            : Employe::query()->whereIn('matricule_pointeuse', $matricules)->pluck('matricule_pointeuse')->map(fn ($matricule) => (string) $matricule)->all();
        $inconnus = array_values(array_diff($matricules, $connus));
        sort($inconnus);

        $import = $this->importateur->appliquer(
            new ResultatLecture($this->lignes(array_filter($passages, fn (PointageBrut $passage) => in_array($passage->matricule, $connus, true)))),
            'Synchronisation automatique du '.$maintenant->format('d/m/Y'),
            null,
            synchronisation: true,
        );

        $etat->enregistrerLaReussite(count($passages), $inconnus);

        return new ResultatSynchronisation(count($passages), $import->pointagesCrees, $import->pointagesMisAJour, $inconnus);
    }

    /**
     * Par employé et par jour : le premier passage est l'arrivée, le dernier est le départ, à condition d'être
     * assez éloigné du premier pour n'être pas un double badgeage.
     *
     * @param  array<int, PointageBrut>  $passages  triés du plus ancien au plus récent
     * @return list<LignePointeuse>
     */
    private function lignes(array $passages): array
    {
        $ecart = (int) config('pointeuse.synchronisation.ecart_minimal_minutes', 10);
        $parJournee = [];

        foreach ($passages as $passage) {
            $parJournee[$passage->matricule.'|'.$passage->moment->toDateString()][] = $passage;
        }

        $lignes = [];

        foreach ($parJournee as $passagesDeLaJournee) {
            $premier = $passagesDeLaJournee[0];
            $dernier = $passagesDeLaJournee[array_key_last($passagesDeLaJournee)];

            $lignes[] = $this->ligne(count($lignes) + 1, $premier, TypeEvenementPointeuse::Entree);

            if ($dernier->moment->diffInMinutes($premier->moment, true) >= $ecart) {
                $lignes[] = $this->ligne(count($lignes) + 1, $dernier, TypeEvenementPointeuse::Sortie);
            }
        }

        return $lignes;
    }

    private function ligne(int $numero, PointageBrut $passage, TypeEvenementPointeuse $type): LignePointeuse
    {
        return new LignePointeuse(
            $numero,
            $passage->matricule,
            $passage->moment->toDateString(),
            $passage->moment->format('H:i:s'),
            $type,
            $passage->matricule.' '.$passage->moment->format('Y-m-d H:i:s'),
        );
    }
}
