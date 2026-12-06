<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Droit;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'employe_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Seul rôle stocké : l'administrateur de l'application, qui possède tous les
     * droits et les attribue aux autres comptes (voir App\Enums\Droit).
     * "DG" et "manager" ne s'attribuent pas : ils découlent de l'organigramme
     * (responsable de la Direction générale, responsable d'une unité).
     */
    public const ROLE_ADMIN = 'admin';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Fiche employé (RH) correspondant à ce compte, si elle est renseignée.
     */
    public function employe(): BelongsTo
    {
        return $this->belongsTo(Employe::class);
    }

    public function estAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }

    /**
     * L'administrateur a tous les droits. Le directeur général a ceux de tous les modules de gestion, sans
     * l'administration de l'application. Les autres comptes ont ceux que l'administrateur leur a attribués
     * dans « Comptes utilisateurs ».
     */
    public function aLeDroit(Droit $droit): bool
    {
        return $this->estAdmin()
            || $this->checkPermissionTo($droit->value, 'web')
            || ($droit->groupe() !== Droit::GROUPE_ADMINISTRATION && $this->estDg());
    }

    /**
     * Droits attribués individuellement, pour l'écran des comptes.
     *
     * @return string[]
     */
    public function droitsAttribues(): array
    {
        return $this->permissions->pluck('name')->all();
    }

    /**
     * Manager : responsable d'au moins une unité organisationnelle.
     */
    public function estManager(): bool
    {
        return $this->employe_id !== null
            && Departement::query()->where('responsable_id', $this->employe_id)->exists();
    }

    /**
     * Directeur général : le compte est lié à la fiche du responsable de l'unité désignée
     * comme Direction générale dans les paramètres. Changer ce responsable change le DG.
     */
    public function estDg(): bool
    {
        if ($this->employe_id === null) {
            return false;
        }

        $direction = ParametresApplication::courants()->direction_generale_id;

        return $direction !== null
            && Departement::query()->whereKey($direction)->where('responsable_id', $this->employe_id)->exists();
    }

    /**
     * Compte dont seul un administrateur modifie l'accès : l'administrateur, le directeur général, un manager
     * et tout compte qui porte des droits attribués. Le reprendre (mot de passe, adresse, fiche liée) donnerait
     * ses droits.
     */
    public function estProtege(): bool
    {
        return $this->estAdmin()
            || $this->estDg()
            || $this->estManager()
            || $this->permissions()->exists();
    }

    // Employés

    /**
     * La liste des employés : les habilités sur tout l'effectif, les managers sur leur équipe.
     */
    public function peutConsulterPersonnel(): bool
    {
        return $this->aLeDroit(Droit::PersonnelConsulter) || $this->estManager();
    }

    /**
     * Ouvrir la fiche détaillée : les habilités, et les managers pour leur équipe. Le périmètre se contrôle à part
     * (voir EmployePolicy).
     */
    public function peutVoirLesFiches(): bool
    {
        return $this->aLeDroit(Droit::PersonnelFiche) || $this->estManager();
    }

    public function peutCreerEmploye(): bool
    {
        return $this->aLeDroit(Droit::PersonnelCreer);
    }

    public function peutModifierEmploye(): bool
    {
        return $this->aLeDroit(Droit::PersonnelModifier);
    }

    public function peutDesactiverEmploye(): bool
    {
        return $this->aLeDroit(Droit::PersonnelDesactiver);
    }

    public function peutSupprimerEmploye(): bool
    {
        return $this->aLeDroit(Droit::PersonnelSupprimer);
    }

    public function peutDelivrerAttestationTravail(): bool
    {
        return $this->aLeDroit(Droit::PersonnelAttestationTravail);
    }

    /**
     * Données sensibles des employés : pièce d'identité, CNSS, compte bancaire.
     */
    public function peutVoirDonneesSensibles(): bool
    {
        return $this->aLeDroit(Droit::PersonnelDonneesSensibles);
    }

    /**
     * Pièces du dossier d'un employé : contrat signé, diplômes, courriers.
     */
    public function peutGererLesPieces(): bool
    {
        return $this->aLeDroit(Droit::PersonnelPieces);
    }

    /**
     * Dossier disciplinaire : sanctions et faits de carrière.
     */
    public function peutGererLaDiscipline(): bool
    {
        return $this->aLeDroit(Droit::PersonnelDiscipline);
    }

    public function peutGererLesAntennes(): bool
    {
        return $this->aLeDroit(Droit::AntennesGerer);
    }

    // Contrats : ils portent les salaires qui alimentent la paie.

    public function peutConsulterContrats(): bool
    {
        return $this->aLeDroit(Droit::ContratsConsulter);
    }

    public function peutCreerContrat(): bool
    {
        return $this->aLeDroit(Droit::ContratsCreer);
    }

    public function peutModifierContrat(): bool
    {
        return $this->aLeDroit(Droit::ContratsModifier);
    }

    public function peutSupprimerContrat(): bool
    {
        return $this->aLeDroit(Droit::ContratsSupprimer);
    }

    // Paie

    /**
     * Historique des fiches de paie et bulletins.
     */
    public function peutConsulterPaie(): bool
    {
        return $this->aLeDroit(Droit::PaieConsulter);
    }

    /**
     * Préparation de la paie : génération des brouillons et ajustements.
     */
    public function peutPreparerPaie(): bool
    {
        return $this->aLeDroit(Droit::PaiePreparer);
    }

    /**
     * Validation de la paie : elle engage les montants, d'où sa séparation d'avec la préparation.
     */
    public function peutValiderPaie(): bool
    {
        return $this->aLeDroit(Droit::PaieValider);
    }

    // Présence

    /**
     * Rapport de présence, sur tout l'effectif ou sur son équipe. Être responsable d'une unité (estManager)
     * ouvre le rapport de son équipe ; un périmètre global sur la liste des employés ne suffit pas.
     */
    public function peutConsulterPresence(): bool
    {
        return $this->aLeDroit(Droit::PresenceConsulter) || $this->estManager();
    }

    /**
     * Saisie et correction des pointages.
     */
    public function peutSaisirPresence(): bool
    {
        return $this->aLeDroit(Droit::PresenceSaisir) || $this->estManager();
    }

    /**
     * Justificatifs d'absence : les enregistrer, les accepter ou les refuser.
     */
    public function peutGererLesJustificatifs(): bool
    {
        return $this->aLeDroit(Droit::PresenceJustificatifs) || $this->estManager();
    }

    /**
     * Import du fichier de la pointeuse.
     */
    public function peutImporterPointages(): bool
    {
        return $this->aLeDroit(Droit::PresenceImporter);
    }

    // Congés

    /**
     * La liste des congés et les soldes, sur tout l'effectif ou sur son équipe.
     */
    public function peutConsulterConges(): bool
    {
        return $this->aLeDroit(Droit::CongesConsulter) || $this->estManager();
    }

    /**
     * Déposer une demande de congé au nom d'un employé : tant que tout le personnel n'a pas de compte, les
     * habilités et les managers saisissent les demandes reçues sur papier pour leur périmètre.
     */
    public function peutSaisirCongePourAutrui(): bool
    {
        return $this->aLeDroit(Droit::CongesSaisirPourAutrui) || $this->estManager();
    }

    /**
     * Corriger à la main le solde de congé d'un employé, dans son formulaire.
     */
    public function peutCorrigerLeSoldeConge(): bool
    {
        return $this->aLeDroit(Droit::CongesSolde);
    }

    /**
     * Conduire le circuit des congés : établir l'attestation (le service du personnel la prépare « pour
     * attribution »), enregistrer la signature du directeur général qui acte le congé, ou refuser la demande.
     */
    public function peutEtablirAttestationConge(): bool
    {
        return $this->aLeDroit(Droit::CongesAttestation);
    }

    /**
     * Périmètre de consultation : tout l'effectif pour la direction et les comptes
     * habilités à consulter les dossiers, sinon les unités dont l'utilisateur est
     * responsable.
     */
    public function departementsSupervises(): Builder
    {
        $query = Departement::query();

        if ($this->aPerimetreGlobal()) {
            return $query;
        }

        if ($this->employe_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('responsable_id', $this->employe_id);
    }

    /**
     * Employés dont l'utilisateur peut consulter le dossier, la présence et les congés.
     */
    public function employesSupervises(): Builder
    {
        $query = Employe::query();

        if ($this->aPerimetreGlobal()) {
            return $query;
        }

        if ($this->employe_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('departement', fn (Builder $q) => $q->where('responsable_id', $this->employe_id));
    }

    /**
     * Voit tout l'effectif, et pas seulement son équipe.
     */
    private function aPerimetreGlobal(): bool
    {
        return $this->aLeDroit(Droit::PersonnelConsulter);
    }
}
