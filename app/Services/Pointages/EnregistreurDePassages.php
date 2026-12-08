<?php

namespace App\Services\Pointages;

use App\Models\Employe;
use App\Services\Pointages\Synchronisation\PointageBrut;
use Illuminate\Support\Facades\DB;

/**
 * Garde chaque passage de badge lu à la pointeuse, y compris ceux de la pause que le pointage de la journée (arrivée
 * et départ) ne retient pas. Un passage déjà gardé n'est pas ajouté une seconde fois : relire la journée chaque minute
 * est sans effet. Les matricules que l'application ne connaît pas sont ignorés.
 */
class EnregistreurDePassages
{
    private const TAILLE_LOT = 500;

    /**
     * @param  array<int, PointageBrut>  $passages
     */
    public function enregistrer(array $passages): void
    {
        if ($passages === []) {
            return;
        }

        $matricules = array_values(array_unique(array_map(fn (PointageBrut $passage) => $passage->matricule, $passages)));
        $employes = Employe::query()->whereIn('matricule_pointeuse', $matricules)->pluck('id', 'matricule_pointeuse');
        $lignes = [];

        foreach ($passages as $passage) {
            $employeId = $employes->get($passage->matricule);

            if ($employeId !== null) {
                $lignes[] = [
                    'employe_id' => $employeId,
                    'moment' => $passage->moment->format('Y-m-d H:i:s'),
                    'created_at' => now(),
                ];
            }
        }

        foreach (array_chunk($lignes, self::TAILLE_LOT) as $lot) {
            DB::table('passages_pointeuse')->insertOrIgnore($lot);
        }
    }
}
