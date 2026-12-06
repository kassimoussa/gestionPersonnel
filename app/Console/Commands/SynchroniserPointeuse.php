<?php

namespace App\Console\Commands;

use App\Models\SynchronisationPointeuse;
use App\Services\Pointages\Synchronisation\SynchroniseurPointeuse;
use Illuminate\Console\Command;

class SynchroniserPointeuse extends Command
{
    protected $signature = 'pointeuse:synchroniser
        {--jours=0 : Relire aussi les N jours précédents (rattrapage des pointages arrivés en retard)}';

    protected $description = 'Importe les pointages du jour depuis le logiciel de la pointeuse (planifié chaque minute)';

    public function handle(SynchroniseurPointeuse $synchroniseur): int
    {
        if (! SynchronisationPointeuse::estActive()) {
            $this->components->info('Synchronisation désactivée : renseignez POINTEUSE_SYNCHRO_ACTIVE=true et POINTEUSE_URL dans le fichier .env.');

            return self::SUCCESS;
        }

        $resultat = $synchroniseur->synchroniser(max(0, (int) $this->option('jours')));

        if (! $resultat->aReussi()) {
            $this->components->error($resultat->erreur);

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            '%d passage(s) de badge lu(s) : %d pointage(s) créé(s), %d mis à jour.',
            $resultat->pointagesLus,
            $resultat->pointagesCrees,
            $resultat->pointagesMisAJour,
        ));

        if ($resultat->matriculesInconnus !== []) {
            $this->components->warn('Matricules inconnus de l\'application : '.implode(', ', $resultat->matriculesInconnus).'.');
        }

        return self::SUCCESS;
    }
}
