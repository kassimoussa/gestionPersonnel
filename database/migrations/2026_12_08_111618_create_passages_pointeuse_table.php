<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chaque passage de badge lu à la pointeuse : le pointage de la journée n'en garde que le premier et le dernier,
     * les passages de pause se perdaient. Un employé ne passe pas deux fois au même instant : c'est la clé unique qui
     * rend la relecture d'une journée sans effet.
     *
     * Les arrivées et départs déjà importés sont repris : ce sont des passages réels, les seuls qu'on ait gardés.
     */
    public function up(): void
    {
        Schema::create('passages_pointeuse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employe_id')->constrained('employes')->cascadeOnDelete();
            $table->dateTime('moment');
            $table->timestamp('created_at')->nullable();

            $table->unique(['employe_id', 'moment']);
        });

        $this->reprendreLesPointagesImportes();
    }

    public function down(): void
    {
        Schema::dropIfExists('passages_pointeuse');
    }

    /**
     * Les pointages saisis à la main ne sont pas des passages de badge : ils ne sont pas repris.
     */
    private function reprendreLesPointagesImportes(): void
    {
        DB::table('pointages')->where('source', 'import')->orderBy('id')->chunkById(500, function ($pointages): void {
            $lignes = [];

            foreach ($pointages as $pointage) {
                foreach ([$pointage->heure_arrivee, $pointage->heure_depart] as $heure) {
                    if ($heure !== null) {
                        $lignes[] = [
                            'employe_id' => $pointage->employe_id,
                            'moment' => substr((string) $pointage->date, 0, 10).' '.$heure,
                            'created_at' => now(),
                        ];
                    }
                }
            }

            if ($lignes !== []) {
                DB::table('passages_pointeuse')->insertOrIgnore($lignes);
            }
        });
    }
};
