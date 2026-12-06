<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le lieu de travail de l'employé. Facultatif : les fiches existantes n'ont pas d'antenne tant que le
     * service du personnel ne l'a pas renseignée. La clé étrangère refuse la suppression d'une antenne
     * qui a encore des employés (l'interface l'intercepte avant, avec un message clair).
     */
    public function up(): void
    {
        Schema::table('employes', function (Blueprint $table) {
            $table->foreignId('antenne_id')->nullable()->after('departement_id')->constrained('antennes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('antenne_id');
        });
    }
};
