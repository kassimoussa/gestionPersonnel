<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Corriger le solde de congé d'un employé devient un droit à part (« conges.solde »). Il se faisait dans le
     * formulaire de la fiche : les comptes qui peuvent modifier les fiches le reçoivent, pour que rien ne change,
     * et l'administrateur le retire ensuite à qui il veut.
     */
    public function up(): void
    {
        $nouveau = DB::table($this->table('permissions'))->where('name', 'conges.solde')->where('guard_name', 'web')->value('id')
            ?? DB::table($this->table('permissions'))->insertGetId([
                'name' => 'conges.solde', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            ]);

        $modifier = DB::table($this->table('permissions'))->where('name', 'personnel.modifier')->where('guard_name', 'web')->value('id');
        $cleModele = config('permission.column_names.model_morph_key', 'model_id');

        if ($modifier !== null) {
            foreach (DB::table($this->table('model_has_permissions'))->where('permission_id', $modifier)->get() as $porteur) {
                DB::table($this->table('model_has_permissions'))->updateOrInsert([
                    'permission_id' => $nouveau, 'model_type' => $porteur->model_type, $cleModele => $porteur->{$cleModele},
                ]);
            }

            foreach (DB::table($this->table('role_has_permissions'))->where('permission_id', $modifier)->get() as $porteur) {
                DB::table($this->table('role_has_permissions'))->updateOrInsert(['permission_id' => $nouveau, 'role_id' => $porteur->role_id]);
            }
        }

        // L'administrateur possède tous les droits.
        $adminId = DB::table($this->table('roles'))->where('name', 'admin')->where('guard_name', 'web')->value('id');

        if ($adminId !== null) {
            DB::table($this->table('role_has_permissions'))->updateOrInsert(['permission_id' => $nouveau, 'role_id' => $adminId]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table($this->table('permissions'))->where('name', 'conges.solde')->where('guard_name', 'web')->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table($this->table('model_has_permissions'))->whereIn('permission_id', $ids)->delete();
            DB::table($this->table('role_has_permissions'))->whereIn('permission_id', $ids)->delete();
            DB::table($this->table('permissions'))->whereIn('id', $ids)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function table(string $nom): string
    {
        return config("permission.table_names.{$nom}", $nom);
    }
};
