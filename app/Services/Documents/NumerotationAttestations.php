<?php

namespace App\Services\Documents;

use App\Models\AttestationTravail;
use App\Models\Conge;

/**
 * Numéros des attestations de l'agence : un seul ordre par année civile pour les attestations de
 * travail et de congé, de sorte qu'une référence ne désigne jamais deux documents.
 */
class NumerotationAttestations
{
    /**
     * Prochain numéro de l'année. À appeler dans la transaction qui enregistre l'attestation :
     * les verrous tiennent jusqu'à son écriture.
     */
    public function prochain(int $annee): int
    {
        $dernierConge = Conge::query()
            ->where('annee_attestation', $annee)
            ->lockForUpdate()
            ->max('numero_attestation');

        $dernierTravail = AttestationTravail::query()
            ->where('annee', $annee)
            ->lockForUpdate()
            ->max('numero');

        return max((int) $dernierConge, (int) $dernierTravail) + 1;
    }
}
