<?php

namespace App\Policies;

use App\Models\User;

class ContratPolicy
{
    /**
     * Les contrats portent les salaires : leur liste est réservée aux comptes habilités (service du personnel,
     * DG, administrateur). Les managers n'y ont pas accès.
     */
    public function consulter(User $user): bool
    {
        return $user->peutConsulterContrats();
    }

    public function creer(User $user): bool
    {
        return $user->peutCreerContrat();
    }

    public function modifier(User $user): bool
    {
        return $user->peutModifierContrat();
    }

    public function supprimer(User $user): bool
    {
        return $user->peutSupprimerContrat();
    }
}
