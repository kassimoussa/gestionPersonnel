<?php

namespace Tests\Feature;

use App\Livewire\Employe\Fiche;
use App\Livewire\Employe\Index;
use App\Models\AttestationTravail;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Délivrer une attestation de travail depuis la fiche ou la liste des employés : elle prend
 * un numéro, entre au registre et se télécharge aussitôt.
 */
class DelivranceAttestationTravailTest extends TestCase
{
    use RefreshDatabase;

    private Employe $employe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-20 09:00:00');

        $this->employe = Employe::factory()->create(['actif' => true, 'departement_id' => Departement::factory()->create()->id]);
    }

    public function test_la_fiche_delivre_une_attestation_numerotee_et_la_telecharge(): void
    {
        $rh = $this->creerCompteRh();

        Livewire::actingAs($rh)
            ->test(Fiche::class, ['employe' => $this->employe])
            ->call('delivrerAttestationTravail')
            ->assertRedirect(route('employes.attestation-travail', AttestationTravail::sole()));

        $attestation = AttestationTravail::sole();
        $this->assertSame(1, $attestation->numero);
        $this->assertSame(2026, $attestation->annee);
        $this->assertTrue($attestation->employe->is($this->employe));
        $this->assertTrue($attestation->delivreePar->is($rh));
    }

    public function test_chaque_delivrance_prend_le_numero_suivant(): void
    {
        $composant = Livewire::actingAs($this->creerCompteRh())->test(Fiche::class, ['employe' => $this->employe]);

        $composant->call('delivrerAttestationTravail')->call('delivrerAttestationTravail');

        $this->assertSame([1, 2], AttestationTravail::orderBy('id')->pluck('numero')->all());
    }

    public function test_la_fiche_ne_delivre_rien_sans_le_droit_ou_pour_un_employe_inactif(): void
    {
        $chef = Employe::factory()->create();
        $this->employe->departement->update(['responsable_id' => $chef->id]);

        Livewire::actingAs(User::factory()->create(['employe_id' => $chef->id]))
            ->test(Fiche::class, ['employe' => $this->employe])
            ->call('delivrerAttestationTravail')
            ->assertForbidden();

        $this->employe->update(['actif' => false]);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Fiche::class, ['employe' => $this->employe])
            ->call('delivrerAttestationTravail')
            ->assertForbidden();

        $this->assertSame(0, AttestationTravail::count());
    }

    public function test_la_liste_delivre_l_attestation_d_un_employe_actif(): void
    {
        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->call('delivrerAttestationTravail', $this->employe->id)
            ->assertRedirect(route('employes.attestation-travail', AttestationTravail::sole()));

        $this->assertTrue(AttestationTravail::sole()->employe->is($this->employe));
    }

    public function test_la_liste_ne_delivre_rien_pour_un_employe_inactif(): void
    {
        $this->employe->update(['actif' => false]);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->call('delivrerAttestationTravail', $this->employe->id)
            ->assertForbidden();

        $this->assertSame(0, AttestationTravail::count());
    }

    public function test_la_fiche_garde_l_historique_et_permet_de_retelecharger_sans_nouveau_numero(): void
    {
        $rh = $this->creerCompteRh();
        $attestation = AttestationTravail::factory()->for($this->employe)->create(['annee' => 2026, 'numero' => 12, 'date_attestation' => '2026-09-01 10:00:00']);

        Livewire::actingAs($rh)
            ->test(Fiche::class, ['employe' => $this->employe])
            ->assertSee('Attestations de travail')
            ->assertSee('N° 12/ANEFIP')
            ->assertSee('01/09/2026')
            ->assertSeeHtml(route('employes.attestation-travail', $attestation));

        $this->assertSame(1, AttestationTravail::count());
    }
}
