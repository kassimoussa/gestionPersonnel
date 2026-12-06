<?php

namespace App\Services\Pointages\Synchronisation;

use Carbon\CarbonImmutable;

/**
 * Là où l'application va chercher les pointages : aujourd'hui l'API de ZKBio Time (ClientBioTime). Une autre
 * source (base de données, autre logiciel) n'aurait qu'à respecter ce contrat.
 */
interface SourcePointeuse
{
    /**
     * Tous les passages de badge de la période, du plus ancien au plus récent.
     *
     * @return list<PointageBrut>
     *
     * @throws ErreurPointeuse quand la source ne répond pas ou répond de travers
     */
    public function pointagesEntre(CarbonImmutable $debut, CarbonImmutable $fin): array;
}
