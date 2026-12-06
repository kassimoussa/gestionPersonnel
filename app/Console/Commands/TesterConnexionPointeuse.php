<?php

namespace App\Console\Commands;

use App\Models\Employe;
use App\Services\Pointages\Synchronisation\ErreurPointeuse;
use App\Services\Pointages\Synchronisation\SourcePointeuse;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class TesterConnexionPointeuse extends Command
{
    protected $signature = 'pointeuse:tester-connexion';

    protected $description = 'Vérifie la connexion au logiciel de la pointeuse et montre les pointages du jour, sans rien enregistrer';

    public function handle(SourcePointeuse $source): int
    {
        try {
            $passages = $source->pointagesEntre(CarbonImmutable::today(), CarbonImmutable::now());
        } catch (ErreurPointeuse $erreur) {
            $this->components->error($erreur->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf("Connexion réussie : %d passage(s) de badge aujourd'hui.", count($passages)));

        if ($passages === []) {
            return self::SUCCESS;
        }

        $matricules = array_values(array_unique(array_map(fn ($passage) => $passage->matricule, $passages)));
        $connus = Employe::query()->whereIn('matricule_pointeuse', $matricules)->pluck('matricule_pointeuse')->map(fn ($matricule) => (string) $matricule)->all();

        $this->table(
            ['Matricule', 'Heure', 'Connu de l\'application'],
            array_map(fn ($passage) => [$passage->matricule, $passage->moment->format('d/m/Y H:i:s'), in_array($passage->matricule, $connus, true) ? 'oui' : 'NON'], array_slice($passages, 0, 10)),
        );

        $inconnus = array_diff($matricules, $connus);

        if ($inconnus !== []) {
            $this->components->warn(count($inconnus).' matricule(s) inconnu(s) de l\'application : renseignez le « matricule pointeuse » de ces employés.');
        }

        return self::SUCCESS;
    }
}
