<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * L'état de la synchronisation automatique avec le logiciel de la pointeuse : quand elle a réussi pour la dernière
 * fois, ce qui l'a fait échouer, et les matricules lus que l'application ne connaît pas. Une seule ligne.
 */
class SynchronisationPointeuse extends Model
{
    protected $table = 'synchronisation_pointeuse';

    protected $fillable = [
        'derniere_tentative_at', 'derniere_reussite_at', 'dernier_message', 'echecs_consecutifs', 'pointages_lus', 'matricules_inconnus',
    ];

    protected $casts = [
        'derniere_tentative_at' => 'datetime',
        'derniere_reussite_at' => 'datetime',
        'echecs_consecutifs' => 'integer',
        'pointages_lus' => 'integer',
        'matricules_inconnus' => 'array',
    ];

    public static function courante(): self
    {
        return self::query()->firstOrCreate(['id' => 1]);
    }

    /**
     * La synchronisation est demandée et configurée : sinon l'application reste sur l'import manuel du fichier.
     */
    public static function estActive(): bool
    {
        return (bool) config('pointeuse.synchronisation.active')
            && filled(config('pointeuse.synchronisation.url'));
    }

    /**
     * @param  list<string>  $matriculesInconnus
     */
    public function enregistrerLaReussite(int $pointagesLus, array $matriculesInconnus): void
    {
        $this->update([
            'derniere_tentative_at' => now(),
            'derniere_reussite_at' => now(),
            'dernier_message' => null,
            'echecs_consecutifs' => 0,
            'pointages_lus' => $pointagesLus,
            'matricules_inconnus' => $matriculesInconnus === [] ? null : $matriculesInconnus,
        ]);
    }

    public function enregistrerUnEchec(string $message): void
    {
        $this->update([
            'derniere_tentative_at' => now(),
            'dernier_message' => $message,
            'echecs_consecutifs' => $this->echecs_consecutifs + 1,
        ]);
    }

    /**
     * Active, mais sans synchronisation réussie depuis plus que le délai d'alerte (ou jamais) : les pointages
     * ne sont plus à jour et il faut le dire.
     */
    public function estEnPanne(): bool
    {
        if (! self::estActive()) {
            return false;
        }

        $limite = now()->subMinutes((int) config('pointeuse.synchronisation.alerte_apres_minutes', 15));

        return $this->derniere_reussite_at === null || $this->derniere_reussite_at->lessThan($limite);
    }
}
