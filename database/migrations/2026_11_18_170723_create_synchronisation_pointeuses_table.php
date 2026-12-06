<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * L'état de la synchronisation automatique avec la pointeuse : une seule ligne, mise à jour à chaque minute.
     */
    public function up(): void
    {
        Schema::create('synchronisation_pointeuse', function (Blueprint $table) {
            $table->id();
            $table->timestamp('derniere_tentative_at')->nullable();
            $table->timestamp('derniere_reussite_at')->nullable();
            $table->text('dernier_message')->nullable();
            $table->unsignedInteger('echecs_consecutifs')->default(0);
            $table->unsignedInteger('pointages_lus')->default(0);
            $table->json('matricules_inconnus')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synchronisation_pointeuse');
    }
};
