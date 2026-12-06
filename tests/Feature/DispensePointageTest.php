<?php

namespace Tests\Feature;

use App\Livewire\Employe\Fiche;
use App\Livewire\Employe\Index as EmployesIndex;
use App\Livewire\Presence\Justificatifs;
use App\Livewire\Presence\Rapport;
use App\Livewire\Presence\Saisie;
use App\Models\Antenne;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\Pointage;
use App\Models\User;
use App\Services\Pointages\RapportPresence;
use App\Services\TableauDeBord\Indicateurs;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Certains employés sont dispensés de pointage : ils ne badgent pas, et l'application ne les compte ni présents,
 * ni en retard, ni absents. Ils restent des employés à part entière (dossier, congés, paie).
 */
class DispensePointageTest extends TestCase
{
    use RefreshDatabase;

    private User $compteManager;

    private Employe $pointe;

    private Employe $dispense;

    protected function setUp(): void
    {
        parent::setUp();

        // Mercredi 16 septembre 2026 ; les pointages des 14 et 15 ont été importés.
        $this->travelTo('2026-09-16 12:00:00');

        $manager = Employe::factory()->create();
        $departement = Departement::factory()->create(['nom' => 'Comptabilité', 'responsable_id' => $manager->id]);
        $this->pointe = Employe::factory()->create(['prenom' => 'Moussa', 'nom' => 'Pointe', 'departement_id' => $departement->id, 'date_embauche' => '2026-01-05']);
        $this->dispense = Employe::factory()->create([
            'prenom' => 'Abdi', 'nom' => 'Dispense', 'departement_id' => $departement->id, 'date_embauche' => '2026-01-05', 'dispense_pointage' => true,
        ]);
        $this->compteManager = User::factory()->create(['employe_id' => $manager->id]);
        $this->enregistrerLesPointagesDuJour('2026-09-14', '2026-09-15');
    }

    public function test_un_employe_dispense_n_est_ni_dans_le_rapport_ni_dans_sa_synthese(): void
    {
        $resultat = app(RapportPresence::class)->consulter($this->compteManager, CarbonImmutable::parse('2026-09-13'), CarbonImmutable::parse('2026-09-16'));

        $this->assertSame(['Moussa Pointe'], array_map(fn (array $ligne) => $ligne['employe']->nomComplet(), $resultat['lignes']));
        // Moussa, sans pointage, est absent les 14 et 15 (le 13, rien n'a été importé) ; Abdi, dispensé, n'y entre pas.
        $this->assertSame(1, $resultat['synthese']['employes']);
        $this->assertSame(2, $resultat['synthese']['absences']);
    }

    public function test_le_rapport_dit_qui_est_dispense_de_pointage(): void
    {
        Livewire::actingAs($this->compteManager)->test(Rapport::class)
            ->assertSee('Moussa Pointe')
            ->assertSee('1 employé dispensé de pointage')
            ->assertSee('Abdi Dispense');

        // Les exports suivent le rapport : l'export des absences ne le contient pas.
        $this->actingAs($this->compteManager)
            ->get(route('presence.rapport.absences', ['du' => '2026-09-13', 'au' => '2026-09-16']))
            ->assertOk();
        $this->assertStringNotContainsString(
            'Dispense',
            $this->actingAs($this->compteManager)->get(route('presence.rapport.xlsx', ['du' => '2026-09-13', 'au' => '2026-09-16']))->getContent(),
        );
    }

    public function test_un_employe_dispense_n_ouvre_pas_de_cellule_dans_le_rapport(): void
    {
        Livewire::actingAs($this->compteManager)->test(Rapport::class)
            ->call('ouvrirCellule', $this->dispense->id, '2026-09-14')
            ->assertSet('celluleEmployeId', null);
    }

    public function test_la_fiche_d_un_employe_dispense_le_dit_au_lieu_de_compter_ses_absences(): void
    {
        Livewire::actingAs($this->creerCompteRh())->test(Fiche::class, ['employe' => $this->dispense])
            ->assertSee('Dispensé de pointage')
            ->assertSee("la présence n'est pas suivie", false);

        Livewire::actingAs($this->creerCompteRh())->test(Fiche::class, ['employe' => $this->pointe])
            ->assertDontSee('Dispensé de pointage');
    }

    public function test_le_formulaire_enregistre_la_dispense_et_un_nouvel_employe_pointe(): void
    {
        Livewire::actingAs($this->creerCompteRh())->test(EmployesIndex::class)
            ->call('editer', $this->pointe->id)
            ->assertSet('dispense_pointage', false)
            ->set('dispense_pointage', true)
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertTrue($this->pointe->fresh()->dispense_pointage);

        Livewire::actingAs($this->creerCompteRh())->test(EmployesIndex::class)
            ->call('editer', $this->dispense->id)
            ->assertSet('dispense_pointage', true);

        Livewire::actingAs($this->creerCompteRh())->test(EmployesIndex::class)
            ->call('nouveau')->set('prenom', 'Awa')->set('nom', 'Nouvelle')
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertFalse(Employe::where('nom', 'Nouvelle')->firstOrFail()->dispense_pointage);
    }

    public function test_la_liste_des_employes_signale_la_dispense(): void
    {
        Livewire::actingAs($this->creerCompteRh())->test(EmployesIndex::class)
            ->assertSee('Dispensé de pointage');
    }

    public function test_un_employe_dispense_sans_matricule_pointeuse_n_est_pas_une_fiche_a_completer(): void
    {
        // Sans matricule pointeuse : le manager, Moussa et le collègue qui a pointé ; Abdi, dispensé, n'en a pas besoin.
        $file = collect(app(Indicateurs::class)->fileDeTravail($this->creerCompteRh()))->keyBy('cle');
        $this->assertStringContainsString('3 sans matricule pointeuse', $file['fiches_incompletes']['detail']);

        // Une fiche complète par ailleurs, mais dispensée et sans matricule, ne compte pas parmi les fiches à compléter.
        $complet = ['date_embauche' => '2026-01-05', 'departement_id' => Departement::factory()->create()->id, 'antenne_id' => Antenne::factory()->create()->id];
        $avant = $file['fiches_incompletes']['nombre'];
        Employe::factory()->create([...$complet, 'matricule_pointeuse' => null, 'dispense_pointage' => true]);

        $this->assertSame($avant, collect(app(Indicateurs::class)->fileDeTravail($this->creerCompteRh()))->keyBy('cle')['fiches_incompletes']['nombre']);
    }

    public function test_la_saisie_et_les_justificatifs_ne_proposent_pas_un_employe_dispense(): void
    {
        foreach ([Saisie::class, Justificatifs::class] as $ecran) {
            $trouves = Livewire::actingAs($this->creerCompteRh())->test($ecran)
                ->set('rechercheEmploye', 'Dispense')
                ->viewData('employesTrouves');

            $this->assertTrue($trouves->isEmpty(), "{$ecran} propose encore l'employé dispensé");
        }
    }

    public function test_les_pointages_d_un_employe_dispense_restent_enregistres(): void
    {
        // S'il badge quand même, rien n'est perdu : la dispense peut être levée plus tard.
        Pointage::factory()->for($this->dispense)->create(['date' => '2026-09-14', 'heure_arrivee' => '08:00:00']);

        $this->dispense->update(['dispense_pointage' => false]);
        $lignes = app(RapportPresence::class)->consulter($this->compteManager, CarbonImmutable::parse('2026-09-14'), CarbonImmutable::parse('2026-09-14'))['lignes'];

        $this->assertContains('Abdi Dispense', array_map(fn (array $ligne) => $ligne['employe']->nomComplet(), $lignes));
    }
}
