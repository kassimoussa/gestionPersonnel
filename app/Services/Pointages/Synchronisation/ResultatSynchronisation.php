<?php

namespace App\Services\Pointages\Synchronisation;

/**
 * Bilan d'une synchronisation : ce qui a été lu, ce qui a changé dans les pointages, et l'erreur éventuelle.
 */
final readonly class ResultatSynchronisation
{
    /**
     * @param  list<string>  $matriculesInconnus  matricules lus que l'application ne connaît pas
     */
    public function __construct(
        public int $pointagesLus = 0,
        public int $pointagesCrees = 0,
        public int $pointagesMisAJour = 0,
        public array $matriculesInconnus = [],
        public ?string $erreur = null,
    ) {}

    public function aReussi(): bool
    {
        return $this->erreur === null;
    }
}
