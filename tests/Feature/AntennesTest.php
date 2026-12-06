<?php

namespace Tests\Feature;

use App\Enums\Droit;
use App\Livewire\Antenne\Index as AntennesIndex;
use App\Livewire\Employe\Fiche;
use App\Livewire\Employe\Index as EmployesIndex;
use App\Models\Antenne;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les antennes : le lieu de travail d'un employé (le siège ou une antenne régionale). Une simple
 * information, tenue par le service du personnel, sans effet sur les droits.
 */
class AntennesTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_service_du_personnel_cree_une_antenne(): void
    {
        Livewire::actingAs($this->creerCompteRh())
            ->test(AntennesIndex::class)
            ->call('nouveau')
            ->assertSet('formulaireOuvert', true)
            ->set('nom', 'Antenne de Tadjourah')
            ->set('localite', 'Tadjourah')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSet('formulaireOuvert', false)
            ->assertSee('Antenne de Tadjourah');

        $this->assertDatabaseHas('antennes', ['nom' => 'Antenne de Tadjourah', 'localite' => 'Tadjourah', 'actif' => true]);
    }

    public function test_le_service_du_personnel_modifie_une_antenne(): void
    {
        $antenne = Antenne::factory()->create(['nom' => 'Antenne de Dikhil', 'localite' => null]);

        Livewire::actingAs($this->creerCompteRh())
            ->test(AntennesIndex::class)
            ->call('editer', $antenne->id)
            ->assertSet('nom', 'Antenne de Dikhil')
            ->set('nom', 'Antenne de Dikhil (région)')
            ->set('localite', 'Dikhil')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(['Antenne de Dikhil (région)', 'Dikhil'], [$antenne->fresh()->nom, $antenne->fresh()->localite]);
    }

    public function test_le_nom_est_obligatoire_et_unique(): void
    {
        $existante = Antenne::factory()->create(['nom' => 'Siège']);
        $service = Livewire::actingAs($this->creerCompteRh())->test(AntennesIndex::class);

        $service->call('nouveau')->set('nom', '')->call('enregistrer')->assertHasErrors(['nom' => 'required']);
        $service->set('nom', 'Siège')->call('enregistrer')->assertHasErrors(['nom' => 'unique']);

        // Enregistrer une antenne sans changer son nom n'est pas un doublon.
        $service->call('editer', $existante->id)->set('localite', 'Djibouti')->call('enregistrer')->assertHasNoErrors();

        $this->assertSame(1, Antenne::count());
    }

    public function test_une_antenne_se_desactive_et_se_reactive_sans_perdre_ses_employes(): void
    {
        $antenne = Antenne::factory()->create();
        $employe = Employe::factory()->create(['antenne_id' => $antenne->id]);

        $service = Livewire::actingAs($this->creerCompteRh())->test(AntennesIndex::class);

        $service->call('basculerActivite', $antenne->id);
        $this->assertFalse($antenne->fresh()->actif);
        $this->assertSame($antenne->id, $employe->fresh()->antenne_id);

        $service->call('basculerActivite', $antenne->id);
        $this->assertTrue($antenne->fresh()->actif);
    }

    public function test_une_antenne_qui_a_des_employes_ne_peut_pas_etre_supprimee(): void
    {
        $occupee = Antenne::factory()->create(['nom' => 'Antenne d\'Obock']);
        Employe::factory()->create(['antenne_id' => $occupee->id]);
        $vide = Antenne::factory()->create();

        $service = Livewire::actingAs($this->creerCompteRh())->test(AntennesIndex::class);

        $service->call('supprimer', $occupee->id)
            ->assertHasErrors(['suppression'])
            ->assertSee("Impossible de supprimer « Antenne d'Obock » : des employés y sont rattachés");
        $this->assertModelExists($occupee);

        $service->call('supprimer', $vide->id)->assertHasNoErrors();
        $this->assertModelMissing($vide);
    }

    public function test_la_base_refuse_aussi_la_suppression_d_une_antenne_occupee(): void
    {
        $antenne = Antenne::factory()->create();
        Employe::factory()->create(['antenne_id' => $antenne->id]);

        $this->expectException(QueryException::class);

        $antenne->delete();
    }

    public function test_seuls_les_comptes_qui_gerent_le_personnel_ouvrent_les_antennes(): void
    {
        $antenne = Antenne::factory()->create();
        $consultation = $this->creerCompteAvecDroits(Droit::PersonnelConsulter);

        $this->get(route('antennes.index'))->assertRedirect(route('login'));
        $this->actingAs($consultation)->get(route('antennes.index'))->assertForbidden();
        $this->actingAs($this->creerCompteRh())->get(route('antennes.index'))->assertOk();
        $this->actingAs($this->creerCompteAdmin())->get(route('antennes.index'))->assertOk();
        $this->actingAs($this->creerCompteDg())->get(route('antennes.index'))->assertOk();

        // Les actions refusent aussi un compte qui n'a que la consultation.
        Livewire::actingAs($consultation)->test(AntennesIndex::class)->assertForbidden();
        $this->assertModelExists($antenne);
    }

    public function test_le_menu_propose_les_antennes_au_service_du_personnel_seulement(): void
    {
        $this->actingAs($this->creerCompteRh())->get(route('dashboard'))->assertSee(route('antennes.index'));
        $this->actingAs($this->creerCompteAvecDroits(Droit::PersonnelConsulter))->get(route('dashboard'))->assertDontSee(route('antennes.index'));
    }

    public function test_le_formulaire_de_l_employe_enregistre_son_antenne(): void
    {
        $antenne = Antenne::factory()->create();

        $formulaire = Livewire::actingAs($this->creerCompteRh())
            ->test(EmployesIndex::class)
            ->call('nouveau')
            ->set('prenom', 'Awa')
            ->set('nom', 'Antenne')
            ->set('antenne_id', $antenne->id)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame($antenne->id, Employe::where('nom', 'Antenne')->firstOrFail()->antenne_id);

        // La liste retrouve l'antenne dans le formulaire de modification, et on peut la retirer.
        $employe = Employe::where('nom', 'Antenne')->firstOrFail();
        $formulaire->call('editer', $employe->id)->assertSet('antenne_id', $antenne->id)->set('antenne_id', null)->call('enregistrer')->assertHasNoErrors();
        $this->assertNull($employe->fresh()->antenne_id);
    }

    public function test_l_antenne_est_facultative_et_doit_exister(): void
    {
        $formulaire = Livewire::actingAs($this->creerCompteRh())
            ->test(EmployesIndex::class)
            ->call('nouveau')
            ->set('prenom', 'Awa')
            ->set('nom', 'Sansantenne');

        $formulaire->set('antenne_id', 9999)->call('enregistrer')->assertHasErrors(['antenne_id']);
        $formulaire->set('antenne_id', null)->call('enregistrer')->assertHasNoErrors();

        $this->assertNull(Employe::where('nom', 'Sansantenne')->firstOrFail()->antenne_id);
    }

    public function test_le_formulaire_ne_propose_que_les_antennes_actives_et_celle_deja_choisie(): void
    {
        $ouverte = Antenne::factory()->create(['nom' => 'Antenne ouverte']);
        $fermee = Antenne::factory()->inactive()->create(['nom' => 'Antenne fermée']);
        $autreFermee = Antenne::factory()->inactive()->create(['nom' => 'Antenne fermée sans employé']);
        $employe = Employe::factory()->create(['antenne_id' => $fermee->id]);

        $composant = Livewire::actingAs($this->creerCompteRh())->test(EmployesIndex::class)->call('nouveau');
        $this->assertSame([$ouverte->id], $composant->viewData('antennesProposees')->pluck('id')->all());

        // Pour l'employé d'une antenne fermée, elle reste proposée : on ne lui retire pas son lieu sans le dire.
        $composant->call('editer', $employe->id);
        $this->assertEqualsCanonicalizing([$ouverte->id, $fermee->id], $composant->viewData('antennesProposees')->pluck('id')->all());
        $this->assertNotContains($autreFermee->id, $composant->viewData('antennesProposees')->pluck('id')->all());
    }

    public function test_la_liste_des_employes_affiche_l_antenne_et_se_filtre_dessus(): void
    {
        $tadjourah = Antenne::factory()->create(['nom' => 'Antenne de Tadjourah']);
        $obock = Antenne::factory()->create(['nom' => 'Antenne d\'Obock']);
        Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Tadjourienne', 'antenne_id' => $tadjourah->id]);
        Employe::factory()->create(['prenom' => 'Idil', 'nom' => 'Obockoise', 'antenne_id' => $obock->id]);
        Employe::factory()->create(['prenom' => 'Hodan', 'nom' => 'Sansantenne', 'antenne_id' => null]);

        $liste = Livewire::actingAs($this->creerCompteRh())->test(EmployesIndex::class)
            ->assertSee('Antenne de Tadjourah')
            ->assertSee('Awa Tadjourienne')->assertSee('Idil Obockoise')->assertSee('Hodan Sansantenne');

        $liste->set('filtreAntenne', (string) $tadjourah->id)
            ->assertSee('Awa Tadjourienne')->assertDontSee('Idil Obockoise')->assertDontSee('Hodan Sansantenne');

        $liste->set('filtreAntenne', 'aucune')
            ->assertSee('Hodan Sansantenne')->assertDontSee('Awa Tadjourienne')->assertDontSee('Idil Obockoise');

        $liste->set('filtreAntenne', '')
            ->assertSee('Awa Tadjourienne')->assertSee('Idil Obockoise')->assertSee('Hodan Sansantenne');
    }

    public function test_un_manager_filtre_son_equipe_par_antenne_sans_voir_les_autres(): void
    {
        $antenne = Antenne::factory()->create();
        $manager = Employe::factory()->create();
        $departement = Departement::factory()->create(['responsable_id' => $manager->id]);
        Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Equipe', 'departement_id' => $departement->id, 'antenne_id' => $antenne->id]);
        Employe::factory()->create(['prenom' => 'Idil', 'nom' => 'Horsequipe', 'antenne_id' => $antenne->id]);

        Livewire::actingAs(User::factory()->create(['employe_id' => $manager->id]))->test(EmployesIndex::class)
            ->set('filtreAntenne', (string) $antenne->id)
            ->assertSee('Awa Equipe')->assertDontSee('Idil Horsequipe');
    }

    public function test_la_fiche_de_l_employe_indique_son_antenne_ou_son_absence(): void
    {
        $antenne = Antenne::factory()->create(['nom' => 'Antenne de Dikhil', 'localite' => 'Dikhil']);
        $rattache = Employe::factory()->create(['antenne_id' => $antenne->id]);
        $libre = Employe::factory()->create();

        Livewire::actingAs($this->creerCompteRh())->test(Fiche::class, ['employe' => $rattache])->assertSee('Antenne de Dikhil');
        Livewire::actingAs($this->creerCompteRh())->test(Fiche::class, ['employe' => $libre])->assertSee('Antenne non renseignée');
    }
}
