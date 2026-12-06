<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Les statuts du circuit de congé à cette date. Ils sont écrits ici, et non lus dans l'énumération
     * de l'application : celle-ci a évolué depuis (voir la migration qui retire les étapes formulaire et
     * visa) et la migration doit rester rejouable sur une base vierge.
     */
    private const STATUTS = ['formulaire_remis', 'vise_par_le_chef', 'attestation_a_signer', 'acte', 'refuse', 'annule'];

    /**
     * L'énumération MySQL de la colonne statut avait été reconstruite à partir des
     * anciens statuts seulement : « attestation_a_signer », qui n'était la
     * traduction d'aucun d'entre eux, y manquait, et l'étape 3 du circuit échouait.
     */
    public function up(): void
    {
        $this->redefinirLeStatut(self::STATUTS);
    }

    public function down(): void
    {
        $this->redefinirLeStatut(array_values(array_diff(self::STATUTS, ['attestation_a_signer'])));
    }

    /**
     * SQLite, utilisé par les tests, stocke la colonne en texte : rien à faire.
     *
     * @param  string[]  $valeurs
     */
    private function redefinirLeStatut(array $valeurs): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $liste = implode(', ', array_map(fn (string $valeur) => "'{$valeur}'", $valeurs));

        DB::statement(
            "ALTER TABLE conges MODIFY statut ENUM({$liste}) NOT NULL DEFAULT 'formulaire_remis'"
        );
    }
};
