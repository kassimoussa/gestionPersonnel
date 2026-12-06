<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Le droit « conges.valider » ne commandait plus aucun écran : tout le circuit des congés, de la saisie à
     * l'enregistrement de la signature du directeur général, est conduit avec « conges.attestation ». Il disparaît
     * du catalogue, des comptes qui l'avaient coché et du rôle administrateur. Aucun accès n'est perdu : il n'en
     * ouvrait aucun.
     */
    public function up(): void
    {
        $ids = DB::table($this->table('permissions'))
            ->where('name', 'conges.valider')
            ->where('guard_name', 'web')
            ->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table($this->table('model_has_permissions'))->whereIn('permission_id', $ids)->delete();
            DB::table($this->table('role_has_permissions'))->whereIn('permission_id', $ids)->delete();
            DB::table($this->table('permissions'))->whereIn('id', $ids)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Rien à rétablir : le droit ne donnait aucun accès, et son code n'existe plus.
     */
    public function down(): void
    {
        //
    }

    private function table(string $nom): string
    {
        return config("permission.table_names.{$nom}", $nom);
    }
};
