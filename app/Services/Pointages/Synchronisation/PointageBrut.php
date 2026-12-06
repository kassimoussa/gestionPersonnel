<?php

namespace App\Services\Pointages\Synchronisation;

use Carbon\CarbonImmutable;

/**
 * Un passage de badge tel que la pointeuse le rapporte : qui, et quand. Le sens (entrée ou sortie) n'est pas
 * retenu : ces machines ne le renseignent pas de façon fiable, il se déduit de l'ordre des passages de la journée.
 */
final readonly class PointageBrut
{
    public function __construct(
        public string $matricule,
        public CarbonImmutable $moment,
    ) {}
}
