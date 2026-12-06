<?php

namespace Tests\Feature;

use App\Enums\Droit;
use App\Livewire\Presence\Import;
use App\Livewire\TableauDeBord\Index as TableauDeBord;
use App\Models\Employe;
use App\Models\Pointage;
use App\Models\SynchronisationPointeuse;
use App\Services\Pointages\Synchronisation\ErreurPointeuse;
use App\Services\Pointages\Synchronisation\PointageBrut;
use App\Services\Pointages\Synchronisation\SourcePointeuse;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les commandes, le planificateur et les écrans de la synchronisation automatique avec la pointeuse.
 */
class SynchronisationPointeuseEcransTest extends TestCase
{
    use RefreshDatabase;

    private object $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-18 10:00:00');
        config(['pointeuse.synchronisation' => [
            'active' => true, 'url' => 'http://zk.test', 'utilisateur' => 'u', 'mot_de_passe' => 'p',
            'ecart_minimal_minutes' => 10, 'alerte_apres_minutes' => 15, 'rattrapage_jours' => 3,
        ]]);

        $this->source = new class implements SourcePointeuse
        {
            /** @var list<PointageBrut> */
            public array $pointages = [];

            public ?ErreurPointeuse $erreur = null;

            public function pointagesEntre(CarbonImmutable $debut, CarbonImmutable $fin): array
            {
                return $this->erreur === null ? $this->pointages : throw $this->erreur;
            }
        };
        $this->app->instance(SourcePointeuse::class, $this->source);
    }

    private function passage(string $matricule, string $moment): void
    {
        $this->source->pointages[] = new PointageBrut($matricule, CarbonImmutable::parse($moment));
    }

    public function test_la_commande_synchronise_et_resume_ce_qu_elle_a_fait(): void
    {
        Employe::factory()->create(['matricule_pointeuse' => '1001']);
        $this->passage('1001', '2026-11-18 07:58:00');
        $this->passage('1001', '2026-11-18 17:30:00');
        $this->passage('9999', '2026-11-18 08:00:00');

        $this->artisan('pointeuse:synchroniser')
            ->expectsOutputToContain('3 passage(s) de badge lu(s) : 1 pointage(s) créé(s), 0 mis à jour.')
            ->expectsOutputToContain('Matricules inconnus de l\'application : 9999.')
            ->assertExitCode(0);

        $this->assertSame(1, Pointage::count());
    }

    public function test_la_commande_echoue_avec_le_message_de_l_erreur(): void
    {
        $this->source->erreur = new ErreurPointeuse('Le logiciel de la pointeuse n\'est pas joignable.');

        $this->artisan('pointeuse:synchroniser')
            ->expectsOutputToContain('pas joignable')
            ->assertExitCode(1);
    }

    public function test_la_commande_ne_fait_rien_tant_que_la_synchronisation_est_desactivee(): void
    {
        config(['pointeuse.synchronisation.active' => false]);
        $this->source->erreur = new ErreurPointeuse('ne doit pas être appelée');

        $this->artisan('pointeuse:synchroniser')->expectsOutputToContain('désactivée')->assertExitCode(0);
        $this->assertSame(0, SynchronisationPointeuse::count());
    }

    public function test_la_commande_de_test_montre_les_pointages_sans_rien_enregistrer(): void
    {
        Employe::factory()->create(['matricule_pointeuse' => '1001']);
        $this->passage('1001', '2026-11-18 07:58:00');
        $this->passage('9999', '2026-11-18 08:00:00');

        $this->artisan('pointeuse:tester-connexion')
            ->expectsOutputToContain('Connexion réussie : 2 passage(s)')
            ->expectsOutputToContain('1 matricule(s) inconnu(s)')
            ->assertExitCode(0);

        $this->assertSame(0, Pointage::count());
    }

    public function test_la_commande_de_test_explique_l_echec(): void
    {
        $this->source->erreur = new ErreurPointeuse('Le logiciel de la pointeuse a refusé les identifiants de connexion.');

        $this->artisan('pointeuse:tester-connexion')->expectsOutputToContain('identifiants')->assertExitCode(1);
    }

    public function test_le_planificateur_lance_la_synchronisation_chaque_minute_et_le_rattrapage_chaque_nuit(): void
    {
        $evenements = collect(app(Schedule::class)->events())->filter(fn ($evenement) => str_contains((string) $evenement->command, 'pointeuse:synchroniser'))->values();

        $this->assertCount(2, $evenements);
        $this->assertSame('* * * * *', $evenements[0]->expression);
        $this->assertSame('30 2 * * *', $evenements[1]->expression);
        $this->assertStringContainsString('--jours=3', $evenements[1]->command);

        // Actif, il passe ; désactivé, il est ignoré.
        $this->assertTrue($evenements[0]->filtersPass($this->app));
        config(['pointeuse.synchronisation.active' => false]);
        $this->assertFalse($evenements[0]->filtersPass($this->app));
    }

    public function test_l_ecran_d_import_montre_l_etat_de_la_synchronisation(): void
    {
        $compte = $this->creerCompteAvecDroits(Droit::PresenceImporter);
        SynchronisationPointeuse::courante()->enregistrerLaReussite(42, ['8888', '9999']);

        Livewire::actingAs($compte)->test(Import::class)
            ->assertSee('Synchronisation automatique avec la pointeuse')
            ->assertSee('Dernière synchronisation réussie : 18/11/2026 à 10:00')
            ->assertSee('42 passage(s) de badge lu(s)')
            ->assertSee('2 matricule(s) lu(s) dans la pointeuse sont inconnus')
            ->assertSee('8888, 9999')
            ->assertDontSee('Les pointages ne sont plus à jour');
    }

    public function test_l_ecran_d_import_signale_une_synchronisation_interrompue(): void
    {
        $compte = $this->creerCompteAvecDroits(Droit::PresenceImporter);
        $etat = SynchronisationPointeuse::courante();
        $etat->enregistrerLaReussite(10, []);
        $this->travel(20)->minutes();
        $etat->fresh()->enregistrerUnEchec("Le logiciel de la pointeuse n'est pas joignable.");

        Livewire::actingAs($compte)->test(Import::class)
            ->assertSee('Les pointages ne sont plus à jour')
            ->assertSee('1 échec(s) de suite')
            ->assertSee('pas joignable');
    }

    public function test_synchroniser_maintenant_lance_la_synchronisation_depuis_l_ecran(): void
    {
        $compte = $this->creerCompteAvecDroits(Droit::PresenceImporter);
        Employe::factory()->create(['matricule_pointeuse' => '1001']);
        $this->passage('1001', '2026-11-18 07:58:00');

        Livewire::actingAs($compte)->test(Import::class)
            ->call('synchroniserMaintenant')
            ->assertSee('Synchronisation terminée : 1 passage(s) de badge lu(s), 1 pointage(s) créé(s)');

        $this->assertSame(1, Pointage::count());

        $this->source->erreur = new ErreurPointeuse('Identifiants refusés.');
        Livewire::actingAs($compte)->test(Import::class)->call('synchroniserMaintenant')->assertSee('Identifiants refusés.');
    }

    public function test_seuls_ceux_qui_importent_declenchent_la_synchronisation(): void
    {
        Livewire::actingAs($this->creerCompteAvecDroits(Droit::PersonnelConsulter))->test(Import::class)->assertForbidden();
        $this->assertSame(0, SynchronisationPointeuse::count());
    }

    public function test_sans_synchronisation_l_ecran_garde_le_rythme_hebdomadaire(): void
    {
        config(['pointeuse.synchronisation.active' => false]);
        $compte = $this->creerCompteAvecDroits(Droit::PresenceImporter);

        Livewire::actingAs($compte)->test(Import::class)
            ->assertDontSee('Synchronisation automatique avec la pointeuse')
            ->assertSee("Aucun pointage n'a encore été importé.", false)
            ->call('synchroniserMaintenant')->assertNotFound();
    }

    public function test_le_tableau_de_bord_alerte_seulement_quand_la_synchronisation_est_interrompue(): void
    {
        $compte = $this->creerCompteAvecDroits(Droit::PresenceImporter);

        // Jamais réussie : l'alerte, et plus le rappel de l'import hebdomadaire.
        Livewire::actingAs($compte)->test(TableauDeBord::class)
            ->assertSee('La synchronisation avec la pointeuse est interrompue')
            ->assertDontSee("Les pointages n'ont pas été importés depuis", false);

        SynchronisationPointeuse::courante()->enregistrerLaReussite(5, []);
        Livewire::actingAs($compte)->test(TableauDeBord::class)
            ->assertDontSee('La synchronisation avec la pointeuse est interrompue')
            ->assertDontSee("Aucun pointage n'a encore été importé", false);

        // Les comptes qui n'importent pas ne voient jamais cette alerte.
        $this->travel(30)->minutes();
        Livewire::actingAs($this->creerCompteAvecDroits(Droit::PersonnelConsulter))->test(TableauDeBord::class)
            ->assertDontSee('La synchronisation avec la pointeuse est interrompue');
    }
}
