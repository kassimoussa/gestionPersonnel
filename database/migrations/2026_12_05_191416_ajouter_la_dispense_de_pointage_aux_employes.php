<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Un employé dispensé de pointage ne badge pas : la présence ne le compte ni présent, ni en retard, ni
     * absent. Personne n'est dispensé tant que le service du personnel ne l'a pas indiqué dans la fiche.
     */
    public function up(): void
    {
        Schema::table('employes', function (Blueprint $table) {
            $table->boolean('dispense_pointage')->default(false)->after('matricule_pointeuse');
        });
    }

    public function down(): void
    {
        Schema::table('employes', function (Blueprint $table) {
            $table->dropColumn('dispense_pointage');
        });
    }
};
