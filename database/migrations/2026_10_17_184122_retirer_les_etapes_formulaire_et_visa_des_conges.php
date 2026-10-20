<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Le service du personnel saisit la demande quand l'employé rapporte sa lettre
     * visée par son chef : les étapes « formulaire remis » et « visé par le chef »
     * n'existent plus. Les demandes qui y étaient restées attendent leur attestation.
     */
    private const ANCIENNES_ETAPES = ['formulaire_remis', 'vise_par_le_chef'];

    private const STATUTS_ACTUELS = ['attestation_a_signer', 'acte', 'refuse', 'annule'];

    public function up(): void
    {
        DB::table('conges')
            ->whereIn('statut', self::ANCIENNES_ETAPES)
            ->update(['statut' => 'attestation_a_signer']);

        $this->redefinirLeStatut(self::STATUTS_ACTUELS, 'attestation_a_signer');
    }

    public function down(): void
    {
        $this->redefinirLeStatut(array_merge(self::ANCIENNES_ETAPES, self::STATUTS_ACTUELS), 'formulaire_remis');
    }

    /**
     * Redéfinit l'énumération de la colonne statut. SQLite ne connaît pas ENUM :
     * la colonne y est un texte, rien à faire.
     *
     * @param  string[]  $valeurs
     */
    private function redefinirLeStatut(array $valeurs, string $defaut): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $liste = implode(', ', array_map(fn (string $valeur) => "'{$valeur}'", $valeurs));

        DB::statement("ALTER TABLE conges MODIFY statut ENUM({$liste}) NOT NULL DEFAULT '{$defaut}'");
    }
};
