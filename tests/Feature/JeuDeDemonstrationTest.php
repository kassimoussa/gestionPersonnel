<?php

namespace Tests\Feature;

use App\Livewire\TableauDeBord\Index;
use App\Models\Conge;
use App\Models\Employe;
use App\Models\FichePaie;
use App\Models\User;
use App\Services\Pointages\CouvertureImports;
use App\Services\Pointages\RapportPresence;
use App\Services\TableauDeBord\Indicateurs;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Le jeu de données de démonstration : une agence fictive, complète et cohérente, pour présenter
 * l'application sans toucher aux vraies données. Il ne se charge que dans une base vide.
 */
class JeuDeDemonstrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_jeu_de_demonstration_refuse_une_base_qui_contient_deja_des_employes(): void
    {
        Employe::factory()->create();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('base vide');

        $this->seed(DemoSeeder::class);
    }

    public function test_les_comptes_de_demonstration_ont_les_droits_de_leur_profil(): void
    {
        $this->seed(DemoSeeder::class);

        $dg = $this->compte('dg');
        $rh = $this->compte('rh1');
        $paie = $this->compte('paie');

        $this->assertTrue($dg->estDg());
        $this->assertTrue($this->compte('admin')->estAdmin());
        $this->assertTrue($this->compte('rh2')->peutEtablirAttestationConge());

        $this->assertTrue($rh->peutEtablirAttestationConge());
        $this->assertTrue($rh->peutPreparerPaie());
        $this->assertFalse($rh->estDg());
        $this->assertFalse($rh->peutValiderPaie());

        $this->assertTrue($paie->peutPreparerPaie());
        $this->assertTrue($paie->peutConsulterPresence());
        $this->assertFalse($paie->peutSaisirPresence());
        $this->assertFalse($paie->peutEtablirAttestationConge());

        $this->assertTrue(Hash::check(DemoSeeder::MOT_DE_PASSE, $dg->password));
    }

    public function test_le_tableau_de_bord_du_dg_est_plein_sans_rappel_d_import(): void
    {
        $this->seed(DemoSeeder::class);
        $dg = $this->compte('dg');
        $indicateurs = app(Indicateurs::class);

        $taches = collect($indicateurs->fileDeTravail($dg))->pluck('nombre', 'cle');

        $this->assertGreaterThanOrEqual(2, $taches['attestations_a_signer']);
        $this->assertGreaterThanOrEqual(1, $taches['attestations_a_etablir']);
        $this->assertGreaterThanOrEqual(1, $taches['fiches_a_valider']);
        $this->assertGreaterThanOrEqual(1, $taches['contrats']);
        $this->assertSame(1, $taches['sans_contrat']);
        $this->assertArrayNotHasKey('fiches_incompletes', $taches->all());

        $this->assertFalse(app(CouvertureImports::class)->estEnRetard());
        $this->assertGreaterThan(85.0, $indicateurs->presenceDeLaSemaine($dg)['taux']);
        $this->assertGreaterThanOrEqual(1, $indicateurs->enCongeAujourdhui($dg)->count());
        $this->assertGreaterThanOrEqual(8, count($indicateurs->effectifParUnite($dg)));

        // Chaque employé fictif a son antenne : le siège ou une antenne régionale.
        $antennes = $indicateurs->effectifParAntenne($dg);
        $this->assertGreaterThanOrEqual(5, count($antennes));
        $this->assertNotContains('Sans antenne', array_column($antennes, 'nom'));
    }

    public function test_la_nouvelle_embauchee_n_est_comptee_ni_absente_ni_presente_avant_son_arrivee(): void
    {
        $this->seed(DemoSeeder::class);

        $rapport = app(RapportPresence::class)->consulter($this->compte('dg'), CarbonImmutable::today()->subDays(14), CarbonImmutable::today());
        $ligne = collect($rapport['lignes'])->first(fn (array $ligne) => $ligne['employe']->prenom === 'Sagal');

        $this->assertSame(0, $ligne['totaux']['absence']);
        $this->assertSame(0, $ligne['totaux']['present']);
    }

    public function test_la_tendance_de_presence_couvre_huit_semaines_avec_au_moins_un_creux(): void
    {
        $this->seed(DemoSeeder::class);

        $taux = array_column(app(Indicateurs::class)->tendanceDePresence($this->compte('dg')), 'taux');

        $this->assertCount(8, $taux);
        $this->assertNotContains(null, $taux);
        $this->assertLessThan(90.0, min($taux));
        $this->assertGreaterThanOrEqual(95.0, end($taux));
    }

    public function test_la_paie_de_demonstration_couvre_six_mois_et_le_mois_en_cours_est_a_valider(): void
    {
        $this->seed(DemoSeeder::class);

        $mois = app(Indicateurs::class)->masseSalariale($this->compte('paie'));

        $this->assertCount(6, $mois);
        $this->assertNotContains(null, array_column($mois, 'brut'));
        $this->assertSame(0, FichePaie::query()->where('statut', 'brouillon')->where('mois', '!=', now()->month)->count());
        $this->assertGreaterThan(0, FichePaie::query()->where('statut', 'brouillon')->where('mois', now()->month)->count());
    }

    public function test_chaque_ecran_de_la_demonstration_s_ouvre(): void
    {
        $this->seed(DemoSeeder::class);
        $employe = Employe::query()->where('prenom', 'Idil')->firstOrFail();
        $conge = Conge::query()->where('statut', 'acte')->whereNotNull('numero_attestation')->firstOrFail();
        $fiche = FichePaie::query()->where('statut', 'validee')->firstOrFail();

        foreach (['dg', 'rh1', 'paie'] as $cle) {
            $this->actingAs($this->compte($cle));
            Livewire::test(Index::class)->assertOk()->assertSee('À traiter');
        }

        $this->actingAs($this->compte('dg'));
        foreach ([
            'employes.index', 'contrats.index', 'conges.personnel', 'presence.rapport', 'presence.saisie',
            'presence.justificatifs', 'presence.import', 'paie.generation', 'paie.historique',
            'organigramme.index', 'departements.index',
        ] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('employes.fiche', $employe))->assertOk()->assertSee('Idil');
        $this->get(route('conges.attestation', $conge))->assertOk();
        $this->get(route('paie.bulletin', $fiche))->assertOk();

        $this->actingAs($this->compte('admin'));
        $this->get(route('comptes.index'))->assertOk();
        $this->get(route('parametres.index'))->assertOk();
    }

    private function compte(string $cle): User
    {
        return User::query()->where('email', "{$cle}@demo.test")->firstOrFail();
    }
}
