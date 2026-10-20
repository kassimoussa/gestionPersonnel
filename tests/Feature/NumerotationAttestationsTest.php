<?php

namespace Tests\Feature;

use App\Models\AttestationTravail;
use App\Models\Conge;
use App\Models\Employe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Les attestations de travail et de congé suivent le même ordre de références, par année
 * civile : une référence ne désigne jamais deux documents.
 */
class NumerotationAttestationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-20 09:00:00');
    }

    public function test_la_premiere_attestation_de_l_annee_porte_le_numero_un(): void
    {
        $attestation = AttestationTravail::delivrerPour(Employe::factory()->create(), $this->creerCompteRh());

        $this->assertSame(1, $attestation->numero);
        $this->assertSame(2026, $attestation->annee);
        $this->assertSame('1/ANEFIP', $attestation->reference());
    }

    public function test_les_attestations_de_travail_et_de_conge_se_suivent_dans_le_meme_ordre(): void
    {
        $rh = $this->creerCompteRh();
        $employe = Employe::factory()->create();
        Conge::factory()->for($employe)->attestationASigner()->create(['annee_attestation' => 2026, 'numero_attestation' => 7]);

        $this->assertSame(8, AttestationTravail::delivrerPour($employe, $rh)->numero);

        $conge = Conge::factory()->for($employe)->create();
        $conge->etablirAttestationPar($rh);

        $this->assertSame(9, $conge->fresh()->numero_attestation);
        $this->assertSame(10, AttestationTravail::delivrerPour($employe, $rh)->numero);
    }

    public function test_la_numerotation_repart_de_un_chaque_annee(): void
    {
        AttestationTravail::factory()->create(['annee' => 2025, 'numero' => 40]);
        Conge::factory()->attestationASigner()->create(['annee_attestation' => 2025, 'numero_attestation' => 55]);

        $this->assertSame(1, AttestationTravail::delivrerPour(Employe::factory()->create(), $this->creerCompteRh())->numero);
    }

    public function test_l_attestation_garde_l_employe_et_le_compte_qui_l_a_delivree(): void
    {
        $rh = $this->creerCompteRh();
        $employe = Employe::factory()->create();

        $attestation = AttestationTravail::delivrerPour($employe, $rh);

        $this->assertTrue($attestation->employe->is($employe));
        $this->assertTrue($attestation->delivreePar->is($rh));
        $this->assertTrue($attestation->date_attestation->equalTo(now()));
    }
}
