<?php

namespace Tests\Feature;

use App\Livewire\Presence\Import;
use App\Livewire\TableauDeBord\Index as TableauDeBord;
use App\Models\Employe;
use App\Models\ImportPointages;
use App\Models\Pointage;
use App\Models\User;
use App\Services\Pointages\CouvertureImports;
use App\Services\Pointages\ImportateurPointages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Import hebdomadaire de la pointeuse : un fichier couvre une semaine, le journal en garde la période et
 * les totaux, et l'application rappelle l'import quand le dernier jour importé date de plus d'une semaine.
 */
class ImportHebdomadaireTest extends TestCase
{
    use RefreshDatabase;

    /** @var string[] */
    private array $fichiersTemporaires = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Lundi 14 septembre 2026.
        $this->travelTo('2026-09-14 09:00:00');
    }

    protected function tearDown(): void
    {
        foreach ($this->fichiersTemporaires as $fichier) {
            @unlink($fichier);
        }

        parent::tearDown();
    }

    public function test_le_journal_garde_la_periode_couverte_et_les_totaux_de_l_import(): void
    {
        Employe::factory()->create(['matricule_pointeuse' => 'A001']);
        $contenu = "matricule_pointeuse;date;heure;type\n"
            ."A001;2026-09-06;08:00;entree\nA001;2026-09-07;08:00;entree\nA001;2026-09-08;08:00;entree\n"
            ."A001;2026-09-09;08:00;entree\nA001;2026-09-10;08:00;entree\n"
            // Un matricule inconnu le dernier jour : la période du fichier le couvre quand même.
            ."B999;2026-09-11;08:00;entree\n";

        $importateur = app(ImportateurPointages::class);
        $importateur->importer($this->fichier($contenu), 'semaine-37.csv', $this->creerCompteDg());

        $import = ImportPointages::sole();
        $this->assertSame('2026-09-06', $import->date_debut->toDateString());
        $this->assertSame('2026-09-11', $import->date_fin->toDateString());
        $this->assertSame(5, $import->pointages_crees);
        $this->assertSame(0, $import->pointages_mis_a_jour);
        $this->assertSame(0, $import->jours_ignores);

        // Réimporter la même semaine ne crée rien : tout est fusionné.
        $importateur->importer($this->fichier($contenu), 'semaine-37-bis.csv', $this->creerCompteDg());

        $reimport = ImportPointages::orderByDesc('id')->first();
        $this->assertSame(0, $reimport->pointages_crees);
        $this->assertSame(5, $reimport->pointages_mis_a_jour);
    }

    public function test_un_fichier_sans_ligne_valide_n_a_pas_de_periode(): void
    {
        app(ImportateurPointages::class)->importer($this->fichier("colonne;inconnue\n1;2\n"), 'invalide.csv', $this->creerCompteDg());

        $import = ImportPointages::sole();
        $this->assertNull($import->date_debut);
        $this->assertNull($import->date_fin);
    }

    public function test_le_dernier_jour_importe_ignore_les_saisies_manuelles(): void
    {
        $couverture = app(CouvertureImports::class);
        $this->assertNull($couverture->dernierJourImporte());
        $this->assertNull($couverture->joursDepuisLeDernierImport());
        $this->assertTrue($couverture->estEnRetard());

        Pointage::factory()->create(['date' => '2026-09-10']);
        Pointage::factory()->manuel()->create(['date' => '2026-09-12']);

        $this->assertSame('2026-09-10', $couverture->dernierJourImporte()->toDateString());
        $this->assertSame(4, $couverture->joursDepuisLeDernierImport());
        $this->assertFalse($couverture->estEnRetard());
    }

    public function test_l_import_est_en_retard_au_dela_d_une_semaine(): void
    {
        Pointage::factory()->create(['date' => '2026-09-07']);
        $couverture = app(CouvertureImports::class);

        // Exactement sept jours après le dernier jour importé : encore dans le rythme hebdomadaire.
        $this->assertSame(7, $couverture->joursDepuisLeDernierImport());
        $this->assertFalse($couverture->estEnRetard());

        $this->travelTo('2026-09-15 09:00:00');
        $this->assertTrue($couverture->estEnRetard());
    }

    public function test_l_ecran_d_import_donne_le_dernier_jour_importe_et_la_periode_de_chaque_import(): void
    {
        Employe::factory()->create(['matricule_pointeuse' => 'A001']);
        $dg = $this->creerCompteDg();
        app(ImportateurPointages::class)->importer(
            $this->fichier("matricule_pointeuse;date;heure;type\nA001;2026-09-06;08:00;entree\nA001;2026-09-10;08:00;entree\n"),
            'semaine-37.csv',
            $dg,
        );

        Livewire::actingAs($dg)
            ->test(Import::class)
            ->assertSee('Dernier jour importé : 10/09/2026')
            ->assertSee('il y a 4 jours')
            ->assertSee('du 06/09/2026 au 10/09/2026')
            ->assertSee('2 créés')
            ->assertDontSee('en retard');

        $this->travelTo('2026-09-20 09:00:00');

        Livewire::actingAs($dg)
            ->test(Import::class)
            ->assertSee('en retard')
            ->assertSee("n'ont pas été importés depuis 10 jours", false);
    }

    public function test_l_ecran_d_import_invite_a_un_premier_import_quand_il_n_y_en_a_jamais_eu(): void
    {
        Livewire::actingAs($this->creerCompteDg())
            ->test(Import::class)
            ->assertSee("Aucun pointage n'a encore été importé", false)
            ->assertSee('un import par semaine');
    }

    public function test_le_tableau_de_bord_rappelle_l_import_a_ceux_qui_peuvent_le_faire(): void
    {
        $rh = $this->creerCompteRh();

        // Jamais d'import.
        Livewire::actingAs($rh)->test(TableauDeBord::class)
            ->assertSee("Aucun pointage n'a encore été importé", false)
            ->assertSee(route('presence.import'));

        // À jour : pas de rappel.
        Pointage::factory()->create(['date' => '2026-09-12']);
        Livewire::actingAs($rh)->test(TableauDeBord::class)->assertDontSee("pointages n'ont pas été importés", false);

        // En retard : le rappel donne l'ancienneté et la date.
        $this->travelTo('2026-09-25 09:00:00');
        Livewire::actingAs($rh)->test(TableauDeBord::class)
            ->assertSee("pointages n'ont pas été importés depuis 13 jours", false)
            ->assertSee('12/09/2026');
    }

    public function test_le_rappel_ne_s_affiche_pas_aux_comptes_sans_le_droit_d_importer(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(TableauDeBord::class)
            ->assertDontSee("Aucun pointage n'a encore été importé", false)
            ->assertDontSee("pointages n'ont pas été importés", false);
    }

    private function fichier(string $contenu): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'pointages');
        file_put_contents($chemin, $contenu);
        $this->fichiersTemporaires[] = $chemin;

        return $chemin;
    }
}
