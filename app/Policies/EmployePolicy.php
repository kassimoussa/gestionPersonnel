<?php

namespace App\Policies;

use App\Models\Employe;
use App\Models\User;

class EmployePolicy
{
    /**
     * Ouvrir la liste des employés : les comptes habilités, et les managers, qui y voient leur équipe.
     */
    public function consulter(User $user): bool
    {
        return $user->peutConsulterPersonnel();
    }

    public function creer(User $user): bool
    {
        return $user->peutCreerEmploye();
    }

    public function modifier(User $user): bool
    {
        return $user->peutModifierEmploye();
    }

    /**
     * Désactiver ou réactiver un employé, depuis la liste ou avec l'interrupteur du formulaire.
     */
    public function desactiver(User $user): bool
    {
        return $user->peutDesactiverEmploye();
    }

    public function supprimer(User $user): bool
    {
        return $user->peutSupprimerEmploye();
    }

    /**
     * Voir la fiche détaillée d'un employé : les comptes qui ont ce droit, et un manager pour son équipe.
     */
    public function voir(User $user, Employe $employe): bool
    {
        return $user->peutVoirLesFiches()
            && $user->employesSupervises()->whereKey($employe->id)->exists();
    }

    /**
     * Délivrer une attestation de travail : les comptes qui ont ce droit, pour un employé en poste.
     * L'application ne garde pas de date de départ à attester.
     */
    public function delivrerAttestationTravail(User $user, Employe $employe): bool
    {
        return $user->peutDelivrerAttestationTravail() && $employe->actif;
    }

    /**
     * Ouvrir la fiche détaillée d'un employé de son périmètre.
     */
    public function voirLaFiche(User $user, Employe $employe): bool
    {
        return $this->voir($user, $employe);
    }
}
