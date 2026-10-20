<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Registre des attestations de travail délivrées. Le numéro suit l'ordre des références de
     * l'agence, par année civile, et est partagé avec les attestations de congé : une référence
     * ne désigne jamais deux documents.
     */
    public function up(): void
    {
        Schema::create('attestations_travail', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employe_id')->constrained('employes')->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->unsignedInteger('numero');
            $table->foreignId('delivree_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('date_attestation');
            $table->timestamps();

            $table->unique(['annee', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attestations_travail');
    }
};
