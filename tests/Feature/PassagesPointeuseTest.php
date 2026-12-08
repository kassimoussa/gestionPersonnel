<?php

namespace Tests\Feature;

use App\Enums\TypeEvenementPointeuse;
use App\Models\Employe;
use App\Models\PassagePointeuse;
use App\Models\Pointage;
use App\Services\Pointages\ImportateurPointages;
use App\Services\Pointages\LignePointeuse;
use App\Services\Pointages\ResultatLecture;
use App\Services\Pointages\Synchronisation\ErreurPointeuse;
use App\Services\Pointages\Synchronisation\PointageBrut;
use App\Services\Pointages\Synchronisation\SourcePointeuse;
use App\Services\Pointages\Synchronisation\SynchroniseurPointeuse;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Chaque passage de badge lu est gardé, y compris les passages intermédiaires (départ et retour de pause) que le
 * pointage de la journée, réduit à une arrivée et un départ, ne retient pas.
 */
class PassagesPointeuseTest extends TestCase
{
    use RefreshDatabase;

    private Employe $employe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-18 18:00:00');
        config(['pointeuse.synchronisation.ecart_minimal_minutes' => 10]);

        $this->employe = Employe::factory()->create(['matricule_pointeuse' => 'A001']);
    }

    /**
     * @return list<string>
     */
    private function passagesEnregistres(?Employe $employe = null): array
    {
        return PassagePointeuse::query()
            ->where('employe_id', ($employe ?? $this->employe)->id)
            ->orderBy('moment')
            ->get()
            ->map(fn (PassagePointeuse $passage) => $passage->moment->format('Y-m-d H:i:s'))
            ->all();
    }

    /**
     * @param  list<array{0: string, 1: string, 2: TypeEvenementPointeuse}>  $evenements  matricule, « date heure », type
     */
    private function lecture(array $evenements): ResultatLecture
    {
        $lignes = [];

        foreach ($evenements as $rang => [$matricule, $moment, $type]) {
            [$date, $heure] = explode(' ', $moment);
            $lignes[] = new LignePointeuse($rang + 2, $matricule, $date, $heure, $type, "{$matricule} {$moment}");
        }

        return new ResultatLecture($lignes);
    }

    private function journeeDeQuatreBadgeages(string $matricule = 'A001'): ResultatLecture
    {
        return $this->lecture([
            [$matricule, '2026-11-18 07:58:00', TypeEvenementPointeuse::Entree],
            [$matricule, '2026-11-18 12:02:00', TypeEvenementPointeuse::Sortie],
            [$matricule, '2026-11-18 13:05:00', TypeEvenementPointeuse::Entree],
            [$matricule, '2026-11-18 17:31:00', TypeEvenementPointeuse::Sortie],
        ]);
    }

    public function test_l_import_d_un_fichier_garde_chaque_passage_et_le_pointage_reste_arrivee_et_depart(): void
    {
        app(ImportateurPointages::class)->appliquer($this->journeeDeQuatreBadgeages(), 'fichier.csv', null);

        $this->assertSame(
            ['2026-11-18 07:58:00', '2026-11-18 12:02:00', '2026-11-18 13:05:00', '2026-11-18 17:31:00'],
            $this->passagesEnregistres(),
        );

        $pointage = Pointage::sole();
        $this->assertSame('07:58:00', $pointage->heure_arrivee);
        $this->assertSame('17:31:00', $pointage->heure_depart);
    }

    public function test_reimporter_le_meme_fichier_ne_double_aucun_passage(): void
    {
        app(ImportateurPointages::class)->appliquer($this->journeeDeQuatreBadgeages(), 'fichier.csv', null);
        app(ImportateurPointages::class)->appliquer($this->journeeDeQuatreBadgeages(), 'fichier.csv', null);

        $this->assertCount(4, $this->passagesEnregistres());
    }

    public function test_un_matricule_inconnu_n_enregistre_aucun_passage(): void
    {
        app(ImportateurPointages::class)->appliquer($this->journeeDeQuatreBadgeages('INCONNU'), 'fichier.csv', null);

        $this->assertSame(0, PassagePointeuse::count());
    }

    public function test_la_synchronisation_garde_tous_les_passages_du_jour_et_les_relire_n_en_ajoute_pas(): void
    {
        $source = new class implements SourcePointeuse
        {
            /** @var list<PointageBrut> */
            public array $pointages = [];

            public function pointagesEntre(CarbonImmutable $debut, CarbonImmutable $fin): array
            {
                return $this->pointages;
            }
        };

        foreach (['07:58:10', '07:58:40', '12:02:00', '13:05:00', '17:31:00'] as $heure) {
            $source->pointages[] = new PointageBrut('A001', CarbonImmutable::parse("2026-11-18 {$heure}"));
        }
        // Un matricule inconnu de l'application ne laisse rien.
        $source->pointages[] = new PointageBrut('Z999', CarbonImmutable::parse('2026-11-18 08:00:00'));
        $this->app->instance(SourcePointeuse::class, $source);

        app(SynchroniseurPointeuse::class)->synchroniser();
        app(SynchroniseurPointeuse::class)->synchroniser();

        $this->assertSame(
            ['2026-11-18 07:58:10', '2026-11-18 07:58:40', '2026-11-18 12:02:00', '2026-11-18 13:05:00', '2026-11-18 17:31:00'],
            $this->passagesEnregistres(),
        );
        $this->assertSame(5, PassagePointeuse::count());
        $this->assertSame('07:58:10', Pointage::sole()->heure_arrivee);
        $this->assertSame('17:31:00', Pointage::sole()->heure_depart);
    }

    public function test_la_synchronisation_en_erreur_n_enregistre_aucun_passage(): void
    {
        $source = new class implements SourcePointeuse
        {
            public function pointagesEntre(CarbonImmutable $debut, CarbonImmutable $fin): array
            {
                throw new ErreurPointeuse('Injoignable.');
            }
        };
        $this->app->instance(SourcePointeuse::class, $source);

        app(SynchroniseurPointeuse::class)->synchroniser();

        $this->assertSame(0, PassagePointeuse::count());
    }

    public function test_supprimer_un_employe_supprime_ses_passages(): void
    {
        PassagePointeuse::factory()->for($this->employe)->create();

        $this->employe->delete();

        $this->assertSame(0, PassagePointeuse::count());
    }

    public function test_la_migration_reprend_les_arrivees_et_departs_deja_importes_mais_pas_les_saisies(): void
    {
        $manuel = Employe::factory()->create();
        Pointage::factory()->for($this->employe)->create(['date' => '2026-11-16', 'heure_arrivee' => '07:58:12', 'heure_depart' => '17:30:00']);
        Pointage::factory()->for($this->employe)->create(['date' => '2026-11-17', 'heure_arrivee' => '08:05:00', 'heure_depart' => null]);
        Pointage::factory()->for($manuel)->manuel()->create(['date' => '2026-11-16', 'heure_arrivee' => '08:00:00', 'heure_depart' => '17:00:00']);

        Schema::drop('passages_pointeuse');
        (require base_path('database/migrations/'.$this->nomDeLaMigration()))->up();

        $this->assertSame(
            ['2026-11-16 07:58:12', '2026-11-16 17:30:00', '2026-11-17 08:05:00'],
            $this->passagesEnregistres(),
        );
        $this->assertSame([], $this->passagesEnregistres($manuel), 'Une saisie manuelle n\'est pas un passage de badge.');
    }

    private function nomDeLaMigration(): string
    {
        $fichiers = glob(base_path('database/migrations/*_create_passages_pointeuse_table.php'));
        $this->assertCount(1, $fichiers);

        return basename($fichiers[0]);
    }
}
