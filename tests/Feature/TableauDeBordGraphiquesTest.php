<?php

namespace Tests\Feature;

use App\Enums\ProfilDroits;
use App\Livewire\TableauDeBord\Index;
use App\Models\Antenne;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\FichePaie;
use App\Models\Pointage;
use App\Models\User;
use App\Services\TableauDeBord\Indicateurs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les tendances du tableau de bord : le taux de présence des huit dernières semaines, l'effectif par
 * unité et la masse salariale des six derniers mois. Une semaine sans import reste un trou, jamais un
 * zéro : sans pointage importé, rien ne dit que les gens étaient absents.
 */
class TableauDeBordGraphiquesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Lundi 14 septembre 2026 ; weekend configuré : vendredi-samedi.
        $this->travelTo('2026-09-14 10:00:00');
    }

    public function test_la_tendance_de_presence_compte_huit_semaines_qui_finissent_au_dernier_jour_importe(): void
    {
        $this->enregistrerLesPointagesDuJour('2026-09-10');

        $semaines = app(Indicateurs::class)->tendanceDePresence($this->creerCompteRh());

        $this->assertCount(8, $semaines);
        $this->assertSame('2026-07-17', $semaines[0]['debut']->toDateString());
        $this->assertSame('2026-07-23', $semaines[0]['fin']->toDateString());
        $this->assertSame('2026-09-04', $semaines[7]['debut']->toDateString());
        $this->assertSame('2026-09-10', $semaines[7]['fin']->toDateString());
    }

    public function test_le_taux_de_chaque_semaine_vient_du_rapport_et_une_semaine_sans_import_n_a_pas_de_taux(): void
    {
        $this->pointerUneSemaineComplete();

        $semaines = app(Indicateurs::class)->tendanceDePresence($this->creerCompteRh());

        // Semaine du 4 au 10 septembre : tout le monde présent, un retard.
        $this->assertSame(100.0, $semaines[7]['taux']);
        $this->assertSame(1, $semaines[7]['retards']);
        $this->assertSame(0, $semaines[7]['absences']);

        // Semaine du 28 août au 3 septembre : B manque deux jours sur cinq, soit 8 présences pour 10 attendues.
        $this->assertSame(80.0, $semaines[6]['taux']);
        $this->assertSame(2, $semaines[6]['absences']);

        // Semaines sans aucun pointage importé : pas de taux, pas d'absences inventées.
        foreach ([0, 1, 2, 3, 4, 5] as $position) {
            $this->assertNull($semaines[$position]['taux']);
            $this->assertSame(0, $semaines[$position]['absences']);
        }
    }

    public function test_la_derniere_semaine_de_la_tendance_est_celle_de_la_carte_de_presence(): void
    {
        $this->pointerUneSemaineComplete();
        $rh = $this->creerCompteRh();

        $semaines = app(Indicateurs::class)->tendanceDePresence($rh);
        $carte = app(Indicateurs::class)->presenceDeLaSemaine($rh);

        $this->assertSame($carte['taux'], $semaines[7]['taux']);
        $this->assertSame($carte['debut']->toDateString(), $semaines[7]['debut']->toDateString());
    }

    public function test_sans_import_il_n_y_a_pas_de_tendance(): void
    {
        $this->assertSame([], app(Indicateurs::class)->tendanceDePresence($this->creerCompteRh()));
    }

    public function test_le_niveau_de_presence_suit_les_seuils(): void
    {
        $indicateurs = app(Indicateurs::class);

        $this->assertSame('succes', $indicateurs->niveauDePresence(100.0));
        $this->assertSame('succes', $indicateurs->niveauDePresence(95.0));
        $this->assertSame('attention', $indicateurs->niveauDePresence(94.9));
        $this->assertSame('attention', $indicateurs->niveauDePresence(90.0));
        $this->assertSame('danger', $indicateurs->niveauDePresence(89.9));
        $this->assertNull($indicateurs->niveauDePresence(null));
    }

    public function test_l_effectif_par_unite_compte_les_actifs_du_plus_grand_au_plus_petit(): void
    {
        $achats = Departement::factory()->create(['nom' => 'Achats']);
        $finances = Departement::factory()->create(['nom' => 'Finances']);
        Employe::factory()->count(2)->create(['departement_id' => $achats->id]);
        Employe::factory()->count(3)->create(['departement_id' => $finances->id]);
        Employe::factory()->inactif()->create(['departement_id' => $achats->id]);
        Employe::factory()->create(['departement_id' => null]);

        $unites = app(Indicateurs::class)->effectifParUnite($this->creerCompteRh());

        $this->assertSame(
            [['nom' => 'Finances', 'effectif' => 3], ['nom' => 'Achats', 'effectif' => 2], ['nom' => 'Sans unité', 'effectif' => 1]],
            array_map(fn (array $unite) => ['nom' => $unite['nom'], 'effectif' => $unite['effectif']], $unites),
        );
    }

    public function test_les_services_comptent_dans_leur_direction(): void
    {
        $generale = Departement::factory()->create(['nom' => 'Direction générale']);
        $emploi = Departement::factory()->create(['nom' => "Direction de l'Emploi", 'parent_departement_id' => $generale->id]);
        $accueil = Departement::factory()->service()->create(['nom' => 'Service accueil', 'parent_departement_id' => $emploi->id]);
        $antenne = Departement::factory()->service()->create(['nom' => 'Service antennes', 'parent_departement_id' => $accueil->id]);
        $comptable = Departement::factory()->departement()->create(['nom' => 'Service Comptable', 'parent_departement_id' => $generale->id]);

        Employe::factory()->count(2)->create(['departement_id' => $generale->id]);
        Employe::factory()->count(1)->create(['departement_id' => $emploi->id]);
        Employe::factory()->count(3)->create(['departement_id' => $accueil->id]);
        Employe::factory()->count(2)->create(['departement_id' => $antenne->id]);
        Employe::factory()->count(4)->create(['departement_id' => $comptable->id]);

        $unites = app(Indicateurs::class)->effectifParUnite($this->creerCompteRh());

        // Les services et leurs sous-services rejoignent la direction placée sous la Direction générale.
        $this->assertSame(
            [['nom' => "Direction de l'Emploi", 'effectif' => 6], ['nom' => 'Service Comptable', 'effectif' => 4], ['nom' => 'Direction générale', 'effectif' => 2]],
            array_map(fn (array $unite) => ['nom' => $unite['nom'], 'effectif' => $unite['effectif']], $unites),
        );
    }

    public function test_les_plus_petits_groupes_au_dela_de_dix_lignes_sont_regroupes(): void
    {
        foreach (range(1, 12) as $rang) {
            Employe::factory()->count($rang)->create(['departement_id' => Departement::factory()->create(['nom' => "Unité {$rang}"])->id]);
        }

        $unites = app(Indicateurs::class)->effectifParUnite($this->creerCompteRh());

        $this->assertCount(10, $unites);
        $this->assertSame('Unité 12', $unites[0]['nom']);
        $this->assertSame('Unité 4', $unites[8]['nom']);
        $this->assertSame('Autres unités', $unites[9]['nom']);
        // Les trois plus petites : 3 + 2 + 1.
        $this->assertSame(6, $unites[9]['effectif']);
        $this->assertSame(78, array_sum(array_column($unites, 'effectif')));
    }

    public function test_un_responsable_ne_voit_que_les_unites_de_son_perimetre(): void
    {
        $manager = Employe::factory()->create();
        $sienne = Departement::factory()->create(['nom' => 'Sienne', 'responsable_id' => $manager->id]);
        Employe::factory()->count(2)->create(['departement_id' => $sienne->id]);
        Employe::factory()->count(3)->create(['departement_id' => Departement::factory()->create(['nom' => 'Autre'])->id]);

        $unites = app(Indicateurs::class)->effectifParUnite(User::factory()->create(['employe_id' => $manager->id]));

        $this->assertSame([['nom' => 'Sienne', 'effectif' => 2]], array_map(fn (array $unite) => ['nom' => $unite['nom'], 'effectif' => $unite['effectif']], $unites));
        $this->assertSame([], app(Indicateurs::class)->effectifParUnite(User::factory()->create()));
    }

    public function test_la_masse_salariale_somme_le_brut_de_chaque_mois_des_six_derniers_mois(): void
    {
        $employe = Employe::factory()->create();
        FichePaie::factory()->for($employe)->create(['annee' => 2026, 'mois' => 7, 'brut' => 100000]);
        FichePaie::factory()->for(Employe::factory())->create(['annee' => 2026, 'mois' => 7, 'brut' => 50000]);
        FichePaie::factory()->for($employe)->create(['annee' => 2026, 'mois' => 9, 'brut' => 120000]);
        // Hors de la fenêtre de six mois (avril à septembre 2026).
        FichePaie::factory()->for($employe)->create(['annee' => 2026, 'mois' => 3, 'brut' => 999999]);

        $mois = app(Indicateurs::class)->masseSalariale($this->creerCompteRh());

        $this->assertCount(6, $mois);
        $this->assertSame('2026-04', sprintf('%d-%02d', $mois[0]['annee'], $mois[0]['mois']));
        $this->assertSame('2026-09', sprintf('%d-%02d', $mois[5]['annee'], $mois[5]['mois']));
        $this->assertSame(150000.0, $mois[3]['brut']);
        $this->assertNull($mois[4]['brut']);
        $this->assertSame(120000.0, $mois[5]['brut']);
        $this->assertNull($mois[0]['brut']);
    }

    public function test_la_masse_salariale_n_est_pas_une_tendance_avant_deux_mois_de_paie(): void
    {
        $this->assertSame([], app(Indicateurs::class)->masseSalariale($this->creerCompteRh()));

        FichePaie::factory()->for(Employe::factory())->create(['annee' => 2026, 'mois' => 9]);
        $this->assertSame([], app(Indicateurs::class)->masseSalariale($this->creerCompteRh()));

        FichePaie::factory()->for(Employe::factory())->create(['annee' => 2026, 'mois' => 8]);
        $this->assertCount(6, app(Indicateurs::class)->masseSalariale($this->creerCompteRh()));
    }

    public function test_la_masse_salariale_est_reservee_a_ceux_qui_preparent_la_paie(): void
    {
        FichePaie::factory()->for(Employe::factory())->create(['annee' => 2026, 'mois' => 9]);
        FichePaie::factory()->for(Employe::factory())->create(['annee' => 2026, 'mois' => 8]);

        $this->assertSame([], app(Indicateurs::class)->masseSalariale(User::factory()->create()));
    }

    public function test_le_graphique_de_presence_donne_chaque_semaine_et_mene_au_rapport(): void
    {
        $this->pointerUneSemaineComplete();

        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->assertSee('Présence · 8 dernières semaines')
            ->assertSee('80 %')
            ->assertSee('Aucun pointage importé cette semaine')
            ->assertSee(route('presence.rapport', ['du' => '2026-08-28', 'au' => '2026-09-03']))
            ->assertSee(route('presence.rapport', ['du' => '2026-09-04', 'au' => '2026-09-10']));
    }

    public function test_le_graphique_de_presence_est_absent_sans_import_ou_sans_droit_de_presence(): void
    {
        Livewire::actingAs($this->creerCompteRh())->test(Index::class)->assertDontSee('8 dernières semaines');

        $this->pointerUneSemaineComplete();

        Livewire::actingAs(User::factory()->create())->test(Index::class)->assertDontSee('8 dernières semaines');
    }

    public function test_la_carte_de_presence_prend_la_couleur_de_son_niveau(): void
    {
        $this->pointerUneSemaineComplete();

        Livewire::actingAs($this->creerCompteRh())->test(Index::class)->assertSeeHtml('data-ton="succes"');
    }

    public function test_le_graphique_d_effectif_exige_au_moins_deux_unites(): void
    {
        Employe::factory()->count(2)->create(['departement_id' => Departement::factory()->create(['nom' => 'Seule unité'])->id]);

        Livewire::actingAs($this->creerCompteRh())->test(Index::class)->assertDontSee('Effectif par unité');

        Employe::factory()->create(['departement_id' => Departement::factory()->create(['nom' => 'Deuxième unité'])->id]);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->assertSee('Effectif par unité')
            ->assertSee('Seule unité')
            ->assertSee('Deuxième unité');
    }

    public function test_l_effectif_par_antenne_compte_les_actifs_et_isole_ceux_sans_antenne(): void
    {
        $siege = Antenne::factory()->create(['nom' => 'Siège']);
        $obock = Antenne::factory()->create(['nom' => 'Obock']);
        Antenne::factory()->create(['nom' => 'Antenne vide']);
        Employe::factory()->count(3)->create(['antenne_id' => $siege->id]);
        Employe::factory()->count(1)->create(['antenne_id' => $obock->id]);
        Employe::factory()->inactif()->create(['antenne_id' => $obock->id]);
        Employe::factory()->count(2)->create();

        $antennes = app(Indicateurs::class)->effectifParAntenne($this->creerCompteRh());

        $this->assertSame(
            [['nom' => 'Siège', 'effectif' => 3], ['nom' => 'Sans antenne', 'effectif' => 2], ['nom' => 'Obock', 'effectif' => 1]],
            array_map(fn (array $antenne) => ['nom' => $antenne['nom'], 'effectif' => $antenne['effectif']], $antennes),
        );
    }

    public function test_un_responsable_ne_voit_que_les_antennes_de_son_equipe(): void
    {
        $manager = Employe::factory()->create();
        $sienne = Departement::factory()->create(['responsable_id' => $manager->id]);
        $siege = Antenne::factory()->create(['nom' => 'Siège']);
        Employe::factory()->count(2)->create(['departement_id' => $sienne->id, 'antenne_id' => $siege->id]);
        Employe::factory()->count(3)->create(['antenne_id' => Antenne::factory()->create(['nom' => 'Ailleurs'])->id]);

        $antennes = app(Indicateurs::class)->effectifParAntenne(User::factory()->create(['employe_id' => $manager->id]));

        $this->assertSame([['nom' => 'Siège', 'effectif' => 2]], array_map(fn (array $antenne) => ['nom' => $antenne['nom'], 'effectif' => $antenne['effectif']], $antennes));
        $this->assertSame([], app(Indicateurs::class)->effectifParAntenne(User::factory()->create()));
    }

    public function test_le_graphique_d_effectif_par_antenne_exige_au_moins_deux_lignes(): void
    {
        Employe::factory()->count(2)->create();

        // Tout le monde sans antenne : une seule ligne, rien à comparer.
        Livewire::actingAs($this->creerCompteRh())->test(Index::class)->assertDontSee('Effectif par antenne');

        Employe::factory()->create(['antenne_id' => Antenne::factory()->create(['nom' => 'Antenne de Dikhil'])->id]);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->assertSee('Effectif par antenne')
            ->assertSee('Antenne de Dikhil')
            ->assertSee('Sans antenne');
    }

    public function test_le_graphique_de_masse_salariale_apparait_avec_l_historique_de_paie(): void
    {
        FichePaie::factory()->for(Employe::factory())->create(['annee' => 2026, 'mois' => 9]);

        $paie = $this->creerCompteAvecDroits(...ProfilDroits::Paie->droits());
        Livewire::actingAs($paie)->test(Index::class)->assertDontSee('6 derniers mois');

        FichePaie::factory()->for(Employe::factory())->create(['annee' => 2026, 'mois' => 8]);

        Livewire::actingAs($paie)->test(Index::class)->assertSee('Masse salariale · 6 derniers mois');
        Livewire::actingAs(User::factory()->create())->test(Index::class)->assertDontSee('6 derniers mois');
    }

    /**
     * Deux employés. Semaine du 4 au 10 septembre : tous deux présents, A en retard le 8. Semaine du 28 août
     * au 3 septembre : A présent, B seulement les trois premiers jours ouvrés. Rien d'importé avant.
     */
    private function pointerUneSemaineComplete(): void
    {
        $a = Employe::factory()->create(['date_embauche' => '2026-01-05']);
        $b = Employe::factory()->create(['date_embauche' => '2026-01-05']);

        foreach (['2026-09-06', '2026-09-07', '2026-09-09', '2026-09-10', '2026-08-30', '2026-08-31', '2026-09-01', '2026-09-02', '2026-09-03'] as $jour) {
            Pointage::factory()->for($a)->create(['date' => $jour]);
        }
        Pointage::factory()->for($a)->enRetard()->create(['date' => '2026-09-08']);

        foreach (['2026-09-06', '2026-09-07', '2026-09-08', '2026-09-09', '2026-09-10', '2026-08-30', '2026-08-31', '2026-09-01'] as $jour) {
            Pointage::factory()->for($b)->create(['date' => $jour]);
        }
    }
}
