<?php

namespace Tests\Feature;

use App\Models\Employe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Les demandes restées aux anciennes étapes (formulaire remis, visa du chef) sont
 * reprises à l'étape « attestation à faire signer » ; les autres ne bougent pas.
 */
class RetirerEtapesFormulaireEtVisaCongesTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_demandes_aux_anciennes_etapes_attendent_leur_attestation(): void
    {
        $employe = Employe::factory()->create();

        foreach (['formulaire_remis', 'vise_par_le_chef', 'attestation_a_signer', 'acte', 'refuse', 'annule'] as $statut) {
            DB::table('conges')->insert([
                'employe_id' => $employe->id,
                'type' => 'conge_annuel',
                'date_debut' => '2026-09-13',
                'date_fin' => '2026-09-17',
                'nombre_jours' => 5,
                'statut' => $statut,
            ]);
        }

        (require database_path('migrations/2026_10_17_184122_retirer_les_etapes_formulaire_et_visa_des_conges.php'))->up();

        $this->assertEqualsCanonicalizing(
            ['attestation_a_signer', 'attestation_a_signer', 'attestation_a_signer', 'acte', 'refuse', 'annule'],
            DB::table('conges')->pluck('statut')->all(),
        );
    }
}
