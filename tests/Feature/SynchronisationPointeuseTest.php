<?php

namespace Tests\Feature;

use App\Enums\SourcePointage;
use App\Models\Employe;
use App\Models\ImportPointages;
use App\Models\Pointage;
use App\Models\SynchronisationPointeuse;
use App\Services\Pointages\Synchronisation\ErreurPointeuse;
use App\Services\Pointages\Synchronisation\PointageBrut;
use App\Services\Pointages\Synchronisation\SourcePointeuse;
use App\Services\Pointages\Synchronisation\SynchroniseurPointeuse;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La synchronisation automatique : chaque minute, les passages de badge du jour sont relus dans le logiciel de la
 * pointeuse et fusionnés dans les pointages. La première lecture de la journée est l'arrivée, la dernière le départ.
 */
class SynchronisationPointeuseTest extends TestCase
{
    use RefreshDatabase;

    private object $source;

    protected function setUp(): void
    {
        parent::setUp();

        // Mercredi 18 novembre 2026, 10 h.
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

            /** @var list<array{CarbonImmutable, CarbonImmutable}> */
            public array $demandes = [];

            public function pointagesEntre(CarbonImmutable $debut, CarbonImmutable $fin): array
            {
                $this->demandes[] = [$debut, $fin];

                return $this->erreur === null ? $this->pointages : throw $this->erreur;
            }

            public function passer(string $matricule, string $moment): void
            {
                $this->pointages[] = new PointageBrut($matricule, CarbonImmutable::parse($moment));
            }
        };
        $this->app->instance(SourcePointeuse::class, $this->source);
    }

    private function synchroniser(int $jours = 0)
    {
        return app(SynchroniseurPointeuse::class)->synchroniser($jours);
    }

    private function pointage(Employe $employe, string $date = '2026-11-18'): ?Pointage
    {
        return Pointage::where('employe_id', $employe->id)->whereDate('date', $date)->first();
    }

    public function test_la_premiere_lecture_est_l_arrivee_et_la_derniere_le_depart(): void
    {
        $awa = Employe::factory()->create(['matricule_pointeuse' => '1001']);
        foreach (['2026-11-18 07:58:10', '2026-11-18 12:02:00', '2026-11-18 13:05:00'] as $moment) {
            $this->source->passer('1001', $moment);
        }

        $resultat = $this->synchroniser();

        $pointage = $this->pointage($awa);
        $this->assertSame(['07:58:10', '13:05:00', SourcePointage::Import], [$pointage->heure_arrivee, $pointage->heure_depart, $pointage->source]);
        $this->assertSame([1, 0, 3], [$resultat->pointagesCrees, $resultat->pointagesMisAJour, $resultat->pointagesLus]);
    }

    public function test_un_seul_badge_ou_deux_badges_rapproches_ne_font_pas_un_depart(): void
    {
        $seul = Employe::factory()->create(['matricule_pointeuse' => '1001']);
        $double = Employe::factory()->create(['matricule_pointeuse' => '1002']);
        $this->source->passer('1001', '2026-11-18 08:00:00');
        $this->source->passer('1002', '2026-11-18 08:01:00');
        $this->source->passer('1002', '2026-11-18 08:04:00');

        $this->synchroniser();

        $this->assertSame(['08:00:00', null], [$this->pointage($seul)->heure_arrivee, $this->pointage($seul)->heure_depart]);
        $this->assertSame(['08:01:00', null], [$this->pointage($double)->heure_arrivee, $this->pointage($double)->heure_depart]);
    }

    public function test_relire_la_meme_journee_ne_change_rien(): void
    {
        $awa = Employe::factory()->create(['matricule_pointeuse' => '1001']);
        $this->source->passer('1001', '2026-11-18 07:58:00');
        $this->source->passer('1001', '2026-11-18 12:30:00');

        $this->synchroniser();
        $miseAJour = $this->pointage($awa)->updated_at;
        $this->travel(1)->minutes();
        $resultat = $this->synchroniser();

        $this->assertSame([0, 0], [$resultat->pointagesCrees, $resultat->pointagesMisAJour]);
        $this->assertEquals($miseAJour, $this->pointage($awa)->updated_at);
        $this->assertSame(1, ImportPointages::count());
        $this->assertSame(1, ImportPointages::firstOrFail()->pointages_crees);
    }

    public function test_un_nouveau_badge_met_a_jour_le_depart_sans_toucher_l_arrivee(): void
    {
        $awa = Employe::factory()->create(['matricule_pointeuse' => '1001']);
        $this->source->passer('1001', '2026-11-18 07:58:00');
        $this->synchroniser();

        $this->source->passer('1001', '2026-11-18 17:31:00');
        $resultat = $this->synchroniser();

        $this->assertSame(['07:58:00', '17:31:00'], [$this->pointage($awa)->heure_arrivee, $this->pointage($awa)->heure_depart]);
        $this->assertSame([0, 1], [$resultat->pointagesCrees, $resultat->pointagesMisAJour]);
        // Un seul enregistrement pour la journée, aux compteurs cumulés.
        $import = ImportPointages::sole();
        $this->assertSame([1, 1, null], [$import->pointages_crees, $import->pointages_mis_a_jour, $import->importe_par_id]);
        $this->assertSame('Synchronisation automatique du 18/11/2026', $import->nom_fichier);
    }

    public function test_un_pointage_saisi_a_la_main_fait_foi_sans_bruit(): void
    {
        $awa = Employe::factory()->create(['matricule_pointeuse' => '1001']);
        Pointage::factory()->for($awa)->create(['date' => '2026-11-18', 'heure_arrivee' => '09:00:00', 'source' => SourcePointage::Manuel]);
        $this->source->passer('1001', '2026-11-18 07:58:00');
        $this->source->passer('1001', '2026-11-18 12:30:00');

        $resultat = $this->synchroniser();

        $this->assertSame('09:00:00', $this->pointage($awa)->heure_arrivee);
        $this->assertSame([0, 0, 0], [$resultat->pointagesCrees, $resultat->pointagesMisAJour, ImportPointages::count()]);
    }

    public function test_les_matricules_inconnus_sont_signales_sans_etre_importes(): void
    {
        $awa = Employe::factory()->create(['matricule_pointeuse' => '1001']);
        $this->source->passer('1001', '2026-11-18 07:58:00');
        $this->source->passer('9999', '2026-11-18 08:00:00');
        $this->source->passer('8888', '2026-11-18 08:01:00');

        $resultat = $this->synchroniser();

        $this->assertSame(1, Pointage::count());
        $this->assertSame(['8888', '9999'], $resultat->matriculesInconnus);
        $this->assertSame(['8888', '9999'], SynchronisationPointeuse::courante()->matricules_inconnus);
        $this->assertSame(3, SynchronisationPointeuse::courante()->pointages_lus);
    }

    public function test_la_fenetre_lue_commence_au_debut_du_jour_ou_des_jours_de_rattrapage(): void
    {
        $this->synchroniser();
        $this->synchroniser(3);

        [$aujourdhui, $rattrapage] = $this->source->demandes;
        $this->assertSame(['2026-11-18 00:00:00', '2026-11-18 10:00:00'], [$aujourdhui[0]->format('Y-m-d H:i:s'), $aujourdhui[1]->format('Y-m-d H:i:s')]);
        $this->assertSame('2026-11-15 00:00:00', $rattrapage[0]->format('Y-m-d H:i:s'));
    }

    public function test_le_rattrapage_recupere_les_jours_precedents(): void
    {
        $awa = Employe::factory()->create(['matricule_pointeuse' => '1001']);
        $this->source->passer('1001', '2026-11-16 07:50:00');
        $this->source->passer('1001', '2026-11-16 17:10:00');
        $this->source->passer('1001', '2026-11-17 08:05:00');

        $this->synchroniser(3);

        $this->assertSame(['07:50:00', '17:10:00'], [$this->pointage($awa, '2026-11-16')->heure_arrivee, $this->pointage($awa, '2026-11-16')->heure_depart]);
        $this->assertSame('08:05:00', $this->pointage($awa, '2026-11-17')->heure_arrivee);
    }

    public function test_un_echec_est_garde_en_memoire_puis_efface_par_la_reussite(): void
    {
        $this->source->erreur = new ErreurPointeuse('Le logiciel de la pointeuse n\'est pas joignable.');

        $resultat = $this->synchroniser();
        $this->synchroniser();

        $etat = SynchronisationPointeuse::courante();
        $this->assertSame("Le logiciel de la pointeuse n'est pas joignable.", $resultat->erreur);
        $this->assertSame([2, "Le logiciel de la pointeuse n'est pas joignable."], [$etat->echecs_consecutifs, $etat->dernier_message]);
        $this->assertNull($etat->derniere_reussite_at);

        $this->source->erreur = null;
        $this->synchroniser();

        $etat = SynchronisationPointeuse::courante();
        $this->assertSame([0, null], [$etat->echecs_consecutifs, $etat->dernier_message]);
        $this->assertNotNull($etat->derniere_reussite_at);
    }

    public function test_la_panne_est_signalee_apres_le_delai_d_alerte_seulement(): void
    {
        $etat = SynchronisationPointeuse::courante();
        // Jamais réussie : en panne.
        $this->assertTrue($etat->estEnPanne());

        $this->synchroniser();
        $this->assertFalse(SynchronisationPointeuse::courante()->estEnPanne());

        $this->travel(14)->minutes();
        $this->assertFalse(SynchronisationPointeuse::courante()->estEnPanne());
        $this->travel(2)->minutes();
        $this->assertTrue(SynchronisationPointeuse::courante()->estEnPanne());

        // Désactivée, la synchronisation n'est jamais « en panne ».
        config(['pointeuse.synchronisation.active' => false]);
        $this->assertFalse(SynchronisationPointeuse::courante()->estEnPanne());
    }
}
