<?php

namespace App\Policies;

use App\Models\AttestationTravail;
use App\Models\User;

class AttestationTravailPolicy
{
    /**
     * Télécharger une attestation déjà délivrée : les comptes qui peuvent en délivrer, même
     * quand l'employé a quitté l'agence depuis.
     */
    public function telecharger(User $user, AttestationTravail $attestation): bool
    {
        return $user->peutDelivrerAttestationTravail();
    }
}
