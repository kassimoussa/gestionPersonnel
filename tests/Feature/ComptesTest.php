<?php

namespace Tests\Feature;

use App\Enums\Droit;
use App\Livewire\Comptes\Index;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\ParametresApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class ComptesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->creerCompteAdmin();
    }

    public function test_l_ecran_des_comptes_est_reserve_a_l_administrateur(): void
    {
        $this->get('/comptes')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/comptes')->assertForbidden();
        $this->actingAs($this->creerCompteDg())->get('/comptes')->assertForbidden();
        $this->actingAs($this->admin)->get('/comptes')->assertOk()->assertSeeLivewire(Index::class);
    }

    public function test_l_administrateur_cree_un_compte_lie_a_une_fiche_employe(): void
    {
        $employe = Employe::factory()->create(['prenom' => 'Fatouma', 'nom' => 'Ali', 'email' => 'fatouma@anefip.dj']);

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->call('nouveau')
            ->assertSeeHtml('role="dialog"')
            // La fiche se choisit par recherche : nom, matricule ou numéro.
            ->set('rechercheEmploye', 'Fatouma')
            ->assertSee('Fatouma Ali')
            ->call('choisirEmploye', $employe->id)
            ->assertSet('employe_id', $employe->id)
            ->assertSet('name', 'Fatouma Ali')
            ->assertSet('email', 'fatouma@anefip.dj')
            ->set('password', 'MotDePasse-2026')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSee('Fatouma Ali');

        $compte = User::where('email', 'fatouma@anefip.dj')->sole();
        $this->assertSame($employe->id, $compte->employe_id);
        $this->assertTrue(Hash::check('MotDePasse-2026', $compte->password));
        $this->assertNotNull($compte->email_verified_at);
        $this->assertFalse($compte->estAdmin());
    }

    public function test_une_fiche_employe_ne_peut_etre_liee_qu_a_un_seul_compte(): void
    {
        $employe = Employe::factory()->create();
        User::factory()->create(['employe_id' => $employe->id]);

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->call('nouveau')
            ->set('name', 'Doublon')
            ->set('email', 'doublon@anefip.dj')
            ->set('password', 'MotDePasse-2026')
            ->set('employe_id', $employe->id)
            ->call('enregistrer')
            ->assertHasErrors(['employe_id']);
    }

    public function test_le_role_administrateur_se_donne_et_se_retire_sauf_pour_le_dernier(): void
    {
        $compte = User::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->call('editer', $compte->id)
            ->set('admin', true)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertTrue($compte->fresh()->estAdmin());

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->call('editer', $compte->id)
            ->set('admin', false)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertFalse($compte->fresh()->estAdmin());

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->call('editer', $this->admin->id)
            ->set('admin', false)
            ->call('enregistrer')
            ->assertHasErrors(['admin']);

        $this->assertTrue($this->admin->fresh()->estAdmin());
    }

    public function test_le_mot_de_passe_est_conserve_s_il_est_laisse_vide(): void
    {
        $compte = User::factory()->create(['password' => Hash::make('Ancien-2026')]);

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->call('editer', $compte->id)
            ->set('name', 'Nouveau nom')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame('Nouveau nom', $compte->fresh()->name);
        $this->assertTrue(Hash::check('Ancien-2026', $compte->fresh()->password));
    }

    public function test_suppression_d_un_compte_sans_toucher_a_la_fiche_et_protection_de_son_propre_compte(): void
    {
        $employe = Employe::factory()->create();
        $compte = User::factory()->create(['employe_id' => $employe->id]);

        Livewire::actingAs($this->admin)->test(Index::class)->call('supprimer', $compte->id)->assertHasNoErrors();

        $this->assertModelMissing($compte);
        $this->assertModelExists($employe);

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->call('supprimer', $this->admin->id)
            ->assertHasErrors(['suppression']);

        $this->assertModelExists($this->admin);
    }

    public function test_un_gestionnaire_de_comptes_ne_touche_pas_aux_comptes_proteges(): void
    {
        $gestionnaire = $this->creerCompteAvecDroits(Droit::ComptesGerer);
        $dg = $this->creerCompteDg();
        $employeManager = Employe::factory()->create();
        Departement::factory()->create(['responsable_id' => $employeManager->id]);
        $protegés = [
            'administrateur' => $this->admin,
            'directeur général' => $dg,
            'manager' => User::factory()->create(['employe_id' => $employeManager->id]),
            'compte à droits' => $this->creerCompteAvecDroits(Droit::PersonnelConsulter),
            'autre gestionnaire de comptes' => $this->creerCompteAvecDroits(Droit::ComptesGerer),
        ];

        foreach ($protegés as $nature => $compte) {
            $motDePasse = $compte->password;

            // Ni l'ouverture du compte, ni son enregistrement (même en forçant l'identifiant), ni sa suppression.
            Livewire::actingAs($gestionnaire)->test(Index::class)->call('editer', $compte->id)->assertForbidden();
            Livewire::actingAs($gestionnaire)->test(Index::class)
                ->set('editId', $compte->id)->set('name', 'Pris')->set('email', 'pris@anefip.dj')->set('password', 'Piratage-2026!')
                ->call('enregistrer')->assertForbidden();
            Livewire::actingAs($gestionnaire)->test(Index::class)->call('supprimer', $compte->id)->assertForbidden();

            $this->assertSame($motDePasse, $compte->fresh()->password, "Compte {$nature} : mot de passe intact");
            $this->assertNotSame('pris@anefip.dj', $compte->fresh()->email, "Compte {$nature} : adresse intacte");
        }
    }

    public function test_la_liste_ne_propose_pas_de_modifier_un_compte_protege_a_un_gestionnaire(): void
    {
        $gestionnaire = $this->creerCompteAvecDroits(Droit::ComptesGerer);
        $ordinaire = User::factory()->create(['name' => 'Ordinaire']);

        Livewire::actingAs($gestionnaire)->test(Index::class)
            ->assertSeeHtml("editer({$ordinaire->id})")
            ->assertDontSeeHtml("editer({$this->admin->id})")
            ->assertSee('Administrateur requis');

        Livewire::actingAs($this->admin)->test(Index::class)
            ->assertSeeHtml("editer({$ordinaire->id})")
            ->assertSeeHtml("editer({$gestionnaire->id})")
            ->assertDontSee('Administrateur requis');
    }

    public function test_un_gestionnaire_de_comptes_gere_les_comptes_ordinaires(): void
    {
        $gestionnaire = $this->creerCompteAvecDroits(Droit::ComptesGerer);
        $ordinaire = User::factory()->create(['name' => 'Ordinaire']);

        Livewire::actingAs($gestionnaire)->test(Index::class)
            ->call('editer', $ordinaire->id)
            ->set('name', 'Ordinaire renommé')
            ->set('password', 'NouveauMotDePasse-2026')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame('Ordinaire renommé', $ordinaire->fresh()->name);
        $this->assertTrue(Hash::check('NouveauMotDePasse-2026', $ordinaire->fresh()->password));

        Livewire::actingAs($gestionnaire)->test(Index::class)->call('supprimer', $ordinaire->id)->assertHasNoErrors();
        $this->assertNull($ordinaire->fresh());
    }

    public function test_seul_un_administrateur_lie_un_compte_a_la_fiche_du_directeur_general(): void
    {
        $direction = Departement::factory()->create(['nom' => 'Direction générale']);
        $employeDg = Employe::factory()->create(['prenom' => 'Directeur', 'nom' => 'Général', 'departement_id' => $direction->id]);
        $direction->update(['responsable_id' => $employeDg->id]);
        ParametresApplication::courants()->update(['direction_generale_id' => $direction->id]);
        $gestionnaire = $this->creerCompteAvecDroits(Droit::ComptesGerer);

        // La fiche du DG n'est même pas proposée au gestionnaire, et la forcer est refusée.
        $formulaire = Livewire::actingAs($gestionnaire)->test(Index::class)->call('nouveau')
            ->set('rechercheEmploye', 'Directeur')->assertDontSee('Directeur Général');
        $formulaire->set('name', 'Intrus')->set('email', 'intrus@anefip.dj')->set('password', 'MotDePasse-2026')
            ->set('employe_id', $employeDg->id)->call('enregistrer')->assertHasErrors(['employe_id']);
        $this->assertNull(User::where('email', 'intrus@anefip.dj')->first());

        // L'administrateur, lui, le fait.
        Livewire::actingAs($this->admin)->test(Index::class)->call('nouveau')
            ->set('rechercheEmploye', 'Directeur')->assertSee('Directeur Général')
            ->set('name', 'Directeur Général')->set('email', 'dg@anefip.dj')->set('password', 'MotDePasse-2026')
            ->set('employe_id', $employeDg->id)->call('enregistrer')->assertHasNoErrors();
        $this->assertTrue(User::where('email', 'dg@anefip.dj')->firstOrFail()->estDg());
    }

    public function test_les_roles_deduits_de_l_organigramme_sont_affiches(): void
    {
        $dg = $this->creerCompteDg(['prenom' => 'Abdi', 'nom' => 'Directeur']);

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->assertSee('Administrateur')
            ->assertSee('Directeur général')
            ->assertSee('Abdi Directeur');

        $this->assertTrue($dg->estDg());
    }
}
