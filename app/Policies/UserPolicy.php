<?php

namespace App\Policies;

use App\Enums\Droit;
use App\Models\User;

class UserPolicy
{
    /**
     * Modifier ou supprimer un compte depuis « Comptes utilisateurs ». Le droit de gérer les comptes ne
     * permet pas de reprendre un compte plus puissant que soi : changer le mot de passe, l'adresse ou la
     * fiche liée d'un administrateur, du directeur général, d'un manager ou d'un compte à droits reviendrait
     * à en prendre les accès. Ces comptes ne se touchent que par un administrateur.
     */
    public function gerer(User $acteur, User $compte): bool
    {
        return $acteur->aLeDroit(Droit::ComptesGerer)
            && ($acteur->estAdmin() || ! $compte->estProtege());
    }
}
