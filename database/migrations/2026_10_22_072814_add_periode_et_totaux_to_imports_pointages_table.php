<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * L'import se fait une fois par semaine : le journal garde la période couverte par chaque fichier
     * et ce que l'import a fait, pour repérer une semaine oubliée. Les imports plus anciens n'ont ni
     * période ni totaux : leurs colonnes restent vides.
     */
    public function up(): void
    {
        Schema::table('imports_pointages', function (Blueprint $table) {
            $table->date('date_debut')->nullable()->after('nom_fichier');
            $table->date('date_fin')->nullable()->after('date_debut');
            $table->unsignedInteger('pointages_crees')->default(0)->after('nombre_erreurs');
            $table->unsignedInteger('pointages_mis_a_jour')->default(0)->after('pointages_crees');
            $table->unsignedInteger('jours_ignores')->default(0)->after('pointages_mis_a_jour');
        });
    }

    public function down(): void
    {
        Schema::table('imports_pointages', function (Blueprint $table) {
            $table->dropColumn(['date_debut', 'date_fin', 'pointages_crees', 'pointages_mis_a_jour', 'jours_ignores']);
        });
    }
};
