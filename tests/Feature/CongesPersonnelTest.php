<?php

namespace Tests\Feature;

use App\Enums\StatutConge;
use App\Enums\TypeConge;
use App\Livewire\Conges\Personnel;
use App\Models\Conge;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\JourFerie;
use App\Models\ParametresApplication;
use App\Models\SoldeCongeAnnuel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Circuit du congé, conduit par le service du personnel : la demande est saisie
 * quand l'employé rapporte sa lettre visée par son chef, l'attestation est établie
 * aussitôt, puis la signature du directeur général acte le congé.
 */
class CongesPersonnelTest extends TestCase
{
    use RefreshDatabase;

    private Employe $employe;

    private Employe $chef;

    protected function setUp(): void
    {
        parent::setUp();

        // 2026-09-13 est un dimanche ; le weekend configuré est vendredi-samedi.
        $this->travelTo('2026-09-13 09:00:00');

        $this->chef = Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Responsable']);
        $departement = Departement::factory()->create(['nom' => 'Direction Emploi', 'responsable_id' => $this->chef->id]);
        $this->employe = Employe::factory()->create([
            'prenom' => 'Ladane', 'nom' => 'Assoweh', 'sexe' => 'F', 'poste' => 'Coordinatrice',
            'departement_id' => $departement->id,
        ]);
        SoldeCongeAnnuel::factory()->for($this->employe)->create(['annee' => 2026, 'jours_acquis' => 30]);
    }

    public function test_un_employe_sans_responsabilite_n_accede_pas_a_la_page(): void
    {
        $this->get('/conges/personnel')->assertRedirect(route('login'));

        $compte = User::factory()->create(['employe_id' => Employe::factory()->create()->id]);
        $this->actingAs($compte)->get('/conges/personnel')->assertForbidden();
    }

    public function test_le_rh_saisit_la_demande_et_l_attestation_est_etablie_aussitot(): void
    {
        ParametresApplication::courants()->update(['nom_application' => 'ANEFIP']);
        $rh = $this->creerCompteRh();

        $this->actingAs($rh)->get('/conges/personnel')->assertOk()->assertSeeLivewire(Personnel::class);

        Livewire::actingAs($rh)
            ->test(Personnel::class)
            ->call('nouveau')
            ->set('employe_id', $this->employe->id)
            ->set('type', 'conge_annuel')
            ->set('date_debut', '2026-09-13')
            ->set('date_fin', '2026-09-26')
            ->set('motif', 'Congé annuel')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSee('Attestation n° 1/RH');

        $conge = Conge::sole();
        $this->assertSame(StatutConge::AttestationASigner, $conge->statut);
        $this->assertSame($rh->id, $conge->saisi_par_id);
        $this->assertSame(1, $conge->numero_attestation);
        $this->assertSame($rh->id, $conge->attestation_par_id);
        // Deux semaines posées, quatre journées de weekend non décomptées.
        $this->assertEquals(10, $conge->nombre_jours);

        // L'attestation et son récapitulatif sont téléchargeables dès la saisie.
        $this->actingAs($rh)->get(route('conges.attestation', $conge))->assertOk();
        $this->actingAs($rh)->get(route('conges.recapitulatif', $conge))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_le_scan_de_la_lettre_signee_est_facultatif_a_la_saisie(): void
    {
        Storage::fake(Conge::DISQUE);
        $rh = $this->creerCompteRh();

        $composant = Livewire::actingAs($rh)->test(Personnel::class);

        $composant->call('nouveau')
            ->set('employe_id', $this->employe->id)
            ->set('date_debut', '2026-09-13')
            ->set('date_fin', '2026-09-17')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertFalse(Conge::sole()->formulaireSigneRecu());

        $composant->call('nouveau')
            ->set('employe_id', $this->employe->id)
            ->set('date_debut', '2026-09-20')
            ->set('date_fin', '2026-09-24')
            ->set('lettreSignee', UploadedFile::fake()->create('lettre.pdf', 40, 'application/pdf'))
            ->call('enregistrer')
            ->assertHasNoErrors();

        $avecLettre = Conge::orderByDesc('id')->first();
        $this->assertTrue($avecLettre->formulaireSigneRecu());
        Storage::disk(Conge::DISQUE)->assertExists($avecLettre->formulaire_signe_path);
        $this->actingAs($rh)->get(route('conges.piece', [$avecLettre, 'formulaire']))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=lettre.pdf');
    }

    public function test_la_lettre_signee_doit_etre_un_pdf_ou_une_image(): void
    {
        Livewire::actingAs($this->creerCompteRh())
            ->test(Personnel::class)
            ->call('nouveau')
            ->set('employe_id', $this->employe->id)
            ->set('date_debut', '2026-09-13')
            ->set('date_fin', '2026-09-17')
            ->set('lettreSignee', UploadedFile::fake()->create('lettre.docx', 40))
            ->call('enregistrer')
            ->assertHasErrors(['lettreSignee']);

        $this->assertSame(0, Conge::count());
    }

    public function test_le_recapitulatif_se_limite_au_solde_restant_et_aux_conges_pris_dans_l_annee(): void
    {
        SoldeCongeAnnuel::factory()->for($this->employe)->create(['annee' => 2025, 'jours_acquis' => 10]);

        // Pris en 2026 : seuls les congés annuels actés comptent.
        Conge::factory()->for($this->employe)->acte()->create(['date_debut' => '2026-02-02', 'date_fin' => '2026-02-05', 'nombre_jours' => 4]);
        Conge::factory()->for($this->employe)->acte()->create(['date_debut' => '2026-03-09', 'date_fin' => '2026-03-11', 'nombre_jours' => 3]);
        // Écartés de la liste : année précédente, autre type, refusé.
        Conge::factory()->for($this->employe)->acte()->create(['date_debut' => '2025-11-03', 'date_fin' => '2025-11-04', 'nombre_jours' => 2]);
        Conge::factory()->for($this->employe)->acte()->type(TypeConge::Maladie)->create(['date_debut' => '2026-04-13', 'date_fin' => '2026-04-14', 'nombre_jours' => 2]);
        Conge::factory()->for($this->employe)->refuse()->create(['date_debut' => '2026-05-04', 'date_fin' => '2026-05-06', 'nombre_jours' => 3]);
        $demande = Conge::factory()->for($this->employe)->attestationASigner()->create(['date_debut' => '2026-09-13', 'date_fin' => '2026-09-17', 'nombre_jours' => 5]);

        $html = $this->htmlDuRecapitulatif($demande);

        // Droits de 2025 et 2026 : 40 jours, moins 4 + 3 pris en 2026 et 2 pris en 2025.
        $this->assertStringContainsString('Solde de congé restant', $html);
        $this->assertStringContainsString('31,0 j', $html);
        $this->assertStringContainsString('du 02/02/2026 au 05/02/2026', $html);
        $this->assertStringContainsString('du 09/03/2026 au 11/03/2026', $html);
        $this->assertStringContainsString('7,0 j', $html);
        $this->assertStringContainsString('du 13/09/2026 au 17/09/2026', $html);

        foreach (['03/11/2025', '13/04/2026', '04/05/2026', 'Historique', 'Droits acquis', 'Report des années précédentes', 'Dont demande'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
    }

    public function test_le_recapitulatif_signale_l_absence_de_conge_pris_dans_l_annee(): void
    {
        $demande = Conge::factory()->for($this->employe)->attestationASigner()->create(['date_debut' => '2026-09-13', 'date_fin' => '2026-09-17', 'nombre_jours' => 5]);

        $html = $this->htmlDuRecapitulatif($demande);

        $this->assertStringContainsString('Aucun congé pris en 2026', $html);
        $this->assertStringContainsString('30,0 j', $html);
    }

    public function test_la_signature_du_dg_acte_le_conge_et_decompte_le_solde(): void
    {
        Storage::fake(Conge::DISQUE);
        $rh = $this->creerCompteRh();

        $composant = Livewire::actingAs($rh)
            ->test(Personnel::class)
            ->call('nouveau')
            ->set('employe_id', $this->employe->id)
            ->set('date_debut', '2026-09-13')
            ->set('date_fin', '2026-09-17')
            ->call('enregistrer');

        $conge = Conge::sole();

        // Le solde est réservé mais pas encore consommé.
        $this->assertEquals(30, $this->employe->soldeCongeRestant(2026));
        $this->assertEquals(25, $this->employe->soldeCongeDisponible(2026));

        $composant->call('ouvrirSignature', $conge->id)
            ->set('dateSignature', '2026-09-12')
            ->set('attestationSignee', UploadedFile::fake()->create('attestation.pdf', 40, 'application/pdf'))
            ->call('enregistrerSignature')
            ->assertHasNoErrors()
            ->assertSee('Congé acté');

        $conge->refresh();
        $this->assertSame(StatutConge::Acte, $conge->statut);
        $this->assertTrue($conge->attestationSigneeRecue());
        Storage::disk(Conge::DISQUE)->assertExists($conge->attestation_signee_path);
        $this->assertSame($rh->id, $conge->dg_validateur_id);

        // Le solde est maintenant consommé.
        $this->assertEquals(25, $this->employe->soldeCongeRestant(2026));
        $this->assertEquals(25, $this->employe->soldeCongeDisponible(2026));
    }

    public function test_la_signature_du_dg_s_enregistre_sans_scan_de_l_attestation(): void
    {
        $conge = Conge::factory()->for($this->employe)->attestationASigner()->create();

        Livewire::actingAs($this->creerCompteRh())
            ->test(Personnel::class)
            ->call('ouvrirSignature', $conge->id)
            ->set('dateSignature', '2026-09-12')
            ->call('enregistrerSignature')
            ->assertHasNoErrors();

        $conge->refresh();
        $this->assertSame(StatutConge::Acte, $conge->statut);
        $this->assertFalse($conge->attestationSigneeRecue());
    }

    public function test_la_demande_saisie_sans_le_droit_d_attestation_attend_que_le_rh_l_etablisse(): void
    {
        $compteChef = User::factory()->create(['employe_id' => $this->chef->id]);

        Livewire::actingAs($compteChef)
            ->test(Personnel::class)
            ->call('nouveau')
            ->set('employe_id', $this->employe->id)
            ->set('date_debut', '2026-09-13')
            ->set('date_fin', '2026-09-17')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $conge = Conge::sole();
        $this->assertSame(StatutConge::AttestationASigner, $conge->statut);
        $this->assertFalse($conge->attestationEtablie());

        Livewire::actingAs($this->creerCompteRh())
            ->test(Personnel::class)
            ->call('etablirAttestation', $conge->id)
            ->assertHasNoErrors();

        $this->assertSame(1, $conge->fresh()->numero_attestation);
    }

    public function test_la_signature_du_dg_ne_s_enregistre_pas_avant_l_attestation(): void
    {
        $conge = Conge::factory()->for($this->employe)->create();

        Livewire::actingAs($this->creerCompteRh())
            ->test(Personnel::class)
            ->call('ouvrirSignature', $conge->id)
            ->assertForbidden();

        $this->assertSame(StatutConge::AttestationASigner, $conge->fresh()->statut);
    }

    public function test_une_attestation_deja_etablie_ne_se_renumerote_pas(): void
    {
        $conge = Conge::factory()->for($this->employe)->attestationASigner()->create(['numero_attestation' => 7]);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Personnel::class)
            ->call('etablirAttestation', $conge->id)
            ->assertForbidden();

        $this->assertSame(7, $conge->fresh()->numero_attestation);
    }

    public function test_une_demande_peut_etre_refusee_avec_son_motif(): void
    {
        $conge = Conge::factory()->for($this->employe)->attestationASigner()->create([
            'date_debut' => '2026-09-13', 'date_fin' => '2026-09-17', 'nombre_jours' => 5,
        ]);

        $composant = Livewire::actingAs($this->creerCompteRh())
            ->test(Personnel::class)
            ->call('refuser', $conge->id)
            ->assertSet('refusId', $conge->id);

        $composant->set('motifRefus', '')->call('confirmerRefus')->assertHasErrors(['motifRefus']);
        $composant->set('motifRefus', 'Effectif insuffisant')->call('confirmerRefus')->assertHasNoErrors();

        $conge->refresh();
        $this->assertSame(StatutConge::Refuse, $conge->statut);
        $this->assertSame('Effectif insuffisant', $conge->commentaire_refus);

        // Un congé refusé ne consomme ni ne réserve le solde.
        $this->assertEquals(30, $this->employe->soldeCongeDisponible(2026));
    }

    public function test_le_solde_de_l_employe_est_controle_a_la_saisie(): void
    {
        $employe = Employe::factory()->create(['prenom' => 'Warda', 'nom' => 'Salam']);
        SoldeCongeAnnuel::factory()->for($employe)->create(['annee' => 2026, 'jours_acquis' => 5]);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Personnel::class)
            ->call('nouveau')
            ->set('employe_id', $employe->id)
            ->set('type', 'conge_annuel')
            ->set('date_debut', '2026-09-13')
            ->set('date_fin', '2026-09-26')
            ->call('enregistrer')
            ->assertHasErrors(['date_fin']);

        $this->assertSame(0, Conge::count());
    }

    public function test_un_jour_ferie_n_est_pas_decompte(): void
    {
        JourFerie::factory()->create(['date' => '2026-09-16', 'libelle' => 'Fête mobile']);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Personnel::class)
            ->call('nouveau')
            ->set('employe_id', $this->employe->id)
            ->set('type', 'conge_annuel')
            ->set('date_debut', '2026-09-13')
            ->set('date_fin', '2026-09-17')
            ->assertSet('nombreJours', 4)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertEquals(4, Conge::sole()->nombre_jours);
    }

    public function test_conduire_le_circuit_suppose_le_droit_d_etablir_les_attestations(): void
    {
        $compteChef = User::factory()->create(['employe_id' => $this->chef->id]);
        $sienne = Conge::factory()->for($this->employe)->attestationASigner()->create();
        $etrangere = Conge::factory()->attestationASigner()->create();

        // Le chef suit son unité mais ne conduit pas le circuit.
        Livewire::actingAs($compteChef)->test(Personnel::class)->call('ouvrirSignature', $sienne->id)->assertForbidden();

        // Le RH ne sort pas de son périmètre non plus.
        Livewire::actingAs($this->creerCompteRh())->test(Personnel::class)->call('ouvrirSignature', $etrangere->id)->assertHasNoErrors();
    }

    public function test_un_conge_deja_accorde_est_enregistre_comme_acte(): void
    {
        $rh = $this->creerCompteRh();

        Livewire::actingAs($rh)
            ->test(Personnel::class)
            ->call('nouveau')
            ->set('employe_id', $this->employe->id)
            ->set('type', 'conge_annuel')
            ->set('date_debut', '2026-03-02')
            ->set('date_fin', '2026-03-05')
            ->set('dejaAccorde', true)
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSee('enregistré comme déjà accordé');

        $conge = Conge::sole();
        $this->assertSame(StatutConge::Acte, $conge->statut);
        $this->assertFalse($conge->attestationEtablie());
        $this->assertTrue($conge->estEnregistrementRetroactif());
    }

    public function test_une_demande_saisie_par_erreur_se_retire_avant_d_etre_actee(): void
    {
        Storage::fake(Conge::DISQUE);
        $rh = $this->creerCompteRh();

        $enCours = Conge::factory()->for($this->employe)->attestationASigner()->create();
        $actee = Conge::factory()->for($this->employe)->acte()->create(['date_debut' => '2026-02-02', 'date_fin' => '2026-02-05']);

        Livewire::actingAs($rh)->test(Personnel::class)->call('supprimer', $enCours->id)->assertHasNoErrors();
        $this->assertModelMissing($enCours);

        Livewire::actingAs($rh)->test(Personnel::class)->call('supprimer', $actee->id)->assertForbidden();
        $this->assertModelExists($actee);
    }

    public function test_les_pieces_signees_sont_reservees_aux_habilites(): void
    {
        Storage::fake(Conge::DISQUE);

        $chemin = UploadedFile::fake()->create('lettre.pdf', 20, 'application/pdf')
            ->store(Conge::DOSSIER, Conge::DISQUE);
        $conge = Conge::factory()->for($this->employe)->attestationASigner()->create([
            'formulaire_signe_path' => $chemin, 'formulaire_signe_nom' => 'lettre.pdf',
        ]);

        $this->actingAs($this->creerCompteRh())->get(route('conges.piece', [$conge, 'formulaire']))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=lettre.pdf');

        // Aucun agent n'accède aux pièces, pas même le titulaire : elles lui sont remises.
        $sien = User::factory()->create(['employe_id' => $this->employe->id]);
        $this->actingAs($sien)->get(route('conges.piece', [$conge, 'formulaire']))->assertForbidden();

        $intrus = User::factory()->create(['employe_id' => Employe::factory()->create()->id]);
        $this->actingAs($intrus)->get(route('conges.piece', [$conge, 'formulaire']))->assertForbidden();

        // Une pièce non déposée n'existe pas.
        $this->actingAs($this->creerCompteRh())->get(route('conges.piece', [$conge, 'attestation']))->assertNotFound();
    }

    private function htmlDuRecapitulatif(Conge $conge): string
    {
        return $this->htmlDuPdf('conges.recapitulatif', route('conges.recapitulatif', $conge), $this->creerCompteRh());
    }
}
