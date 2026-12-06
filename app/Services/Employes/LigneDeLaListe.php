<?php

namespace App\Services\Employes;

use Carbon\CarbonImmutable;

/**
 * Un agent de la liste officielle, nettoyé et prêt à devenir une fiche employé.
 */
final readonly class LigneDeLaListe
{
    public function __construct(
        public int $numero,
        public string $prenom,
        public string $nom,
        public string $poste,
        public string $departement,
        public ?string $antenne,
        public ?CarbonImmutable $dateEmbauche,
    ) {}

    public function nomComplet(): string
    {
        return "{$this->prenom} {$this->nom}";
    }
}
