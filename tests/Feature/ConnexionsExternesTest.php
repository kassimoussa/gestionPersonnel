<?php

namespace Tests\Feature;

use App\Enums\Droit;
use App\Livewire\Parametres\Connexions;
use App\Mail\MessageDeTest;
use App\Models\ParametresApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Écran « Connexions » : l'administrateur renseigne lui-même la pointeuse (ZKBio Time) et la messagerie (SMTP),
 * au lieu de modifier le fichier .env du serveur, et peut tester chaque connexion avant de s'y fier.
 */
class ConnexionsExternesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->creerCompteAdmin();
        Cache::flush();
    }

    private function simulerLaPointeuse(): void
    {
        Http::fake([
            '*/jwt-api-token-auth/' => Http::response(['token' => 'jeton']),
            '*/iclock/api/transactions/*' => Http::response([
                'data' => [
                    ['emp_code' => '1001', 'punch_time' => now()->format('Y-m-d').' 07:55:00'],
                    ['emp_code' => '1002', 'punch_time' => now()->format('Y-m-d').' 08:05:00'],
                ],
                'next' => null,
            ]),
        ]);
    }

    public function test_l_ecran_est_reserve_a_l_administrateur(): void
    {
        $this->get(route('parametres.connexions'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get(route('parametres.connexions'))->assertForbidden();
        $this->actingAs($this->creerCompteAvecDroits(Droit::ParametresGerer))->get(route('parametres.connexions'))->assertForbidden();

        $this->actingAs($this->admin)->get(route('parametres.connexions'))->assertOk()->assertSeeLivewire(Connexions::class);
    }

    public function test_le_lien_du_menu_n_est_propose_qu_a_l_administrateur(): void
    {
        $this->actingAs($this->admin)->get(route('parametres.index'))->assertSee(route('parametres.connexions'));

        $this->actingAs($this->creerCompteAvecDroits(Droit::ParametresGerer))->get(route('parametres.index'))
            ->assertOk()
            ->assertDontSee(route('parametres.connexions'));
    }

    public function test_les_actions_refusent_un_compte_qui_n_est_pas_administrateur(): void
    {
        Livewire::actingAs($this->creerCompteAvecDroits(Droit::ParametresGerer))
            ->test(Connexions::class)
            ->assertForbidden();
    }

    public function test_les_reglages_de_la_pointeuse_s_enregistrent_avec_un_mot_de_passe_chiffre(): void
    {
        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('pointeuse_active', true)
            ->set('pointeuse_url', 'http://192.168.0.28:8081/')
            ->set('pointeuse_utilisateur', 'lecture')
            ->set('pointeuse_mot_de_passe', 'mot-de-passe-zk')
            ->set('pointeuse_verifier_ssl', false)
            ->call('enregistrerLaPointeuse')
            ->assertHasNoErrors()
            ->assertSet('pointeuse_mot_de_passe', '');

        $parametres = ParametresApplication::courants()->fresh();

        $this->assertTrue((bool) $parametres->pointeuse_active);
        $this->assertSame('http://192.168.0.28:8081', $parametres->pointeuse_url);
        $this->assertSame('lecture', $parametres->pointeuse_utilisateur);
        $this->assertSame('mot-de-passe-zk', $parametres->pointeuse_mot_de_passe);
        $this->assertFalse((bool) $parametres->pointeuse_verifier_ssl);
        $this->assertNotSame('mot-de-passe-zk', DB::table('parametres_application')->value('pointeuse_mot_de_passe'));
    }

    public function test_un_mot_de_passe_laisse_vide_conserve_celui_qui_est_enregistre(): void
    {
        ParametresApplication::courants()->update(['pointeuse_mot_de_passe' => 'ancien-secret', 'pointeuse_url' => 'http://zk.test', 'pointeuse_utilisateur' => 'lecture']);

        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('pointeuse_utilisateur', 'autre')
            ->call('enregistrerLaPointeuse')
            ->assertHasNoErrors();

        $parametres = ParametresApplication::courants()->fresh();

        $this->assertSame('ancien-secret', $parametres->pointeuse_mot_de_passe);
        $this->assertSame('autre', $parametres->pointeuse_utilisateur);
    }

    public function test_les_mots_de_passe_enregistres_ne_sont_jamais_renvoyes_au_navigateur(): void
    {
        ParametresApplication::courants()->update(['pointeuse_mot_de_passe' => 'secret-zk-unique', 'courriel_mot_de_passe' => 'secret-smtp-unique']);

        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->assertSet('pointeuse_mot_de_passe', '')
            ->assertSet('courriel_mot_de_passe', '')
            ->assertDontSee('secret-zk-unique')
            ->assertDontSee('secret-smtp-unique')
            ->assertSee('Un mot de passe est enregistré');
    }

    public function test_les_reglages_de_la_pointeuse_sont_controles(): void
    {
        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('pointeuse_active', true)
            ->set('pointeuse_url', 'pas une adresse')
            ->call('enregistrerLaPointeuse')
            ->assertHasErrors(['pointeuse_url', 'pointeuse_utilisateur', 'pointeuse_mot_de_passe']);

        $this->assertNull(ParametresApplication::courants()->fresh()->pointeuse_url);
    }

    public function test_une_synchronisation_desactivee_n_exige_aucun_reglage(): void
    {
        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('pointeuse_active', false)
            ->call('enregistrerLaPointeuse')
            ->assertHasNoErrors();
    }

    public function test_enregistrer_la_pointeuse_oublie_le_jeton_de_connexion_en_cache(): void
    {
        Cache::put('pointeuse.jeton', 'jeton-de-l-ancien-compte', 600);

        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('pointeuse_active', false)
            ->call('enregistrerLaPointeuse');

        $this->assertFalse(Cache::has('pointeuse.jeton'));
    }

    public function test_la_connexion_a_la_pointeuse_se_teste_avec_les_valeurs_du_formulaire(): void
    {
        $this->simulerLaPointeuse();
        config(['pointeuse.synchronisation.url' => 'http://ancienne-adresse.test']);

        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('pointeuse_url', 'http://zk.test:8081')
            ->set('pointeuse_utilisateur', 'lecture')
            ->set('pointeuse_mot_de_passe', 'mot-de-passe-zk')
            ->call('testerLaPointeuse')
            ->assertSet('retourPointeuseEnErreur', false)
            ->assertSee("Connexion réussie : 2 passage(s) de badge aujourd'hui.");

        Http::assertSent(fn (Request $requete) => str_starts_with($requete->url(), 'http://zk.test:8081/'));
        Http::assertNotSent(fn (Request $requete) => str_contains($requete->url(), 'ancienne-adresse'));
        $this->assertNull(ParametresApplication::courants()->fresh()->pointeuse_url, 'Tester n\'enregistre rien.');
    }

    public function test_le_test_de_la_pointeuse_utilise_le_mot_de_passe_enregistre_si_le_champ_est_vide(): void
    {
        $this->simulerLaPointeuse();
        ParametresApplication::courants()->update(['pointeuse_url' => 'http://zk.test:8081', 'pointeuse_utilisateur' => 'lecture', 'pointeuse_mot_de_passe' => 'secret-enregistre']);

        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->call('testerLaPointeuse')
            ->assertSet('retourPointeuseEnErreur', false);

        Http::assertSent(fn (Request $requete) => str_contains($requete->url(), 'jwt-api-token-auth') && $requete['password'] === 'secret-enregistre');
    }

    public function test_un_refus_de_la_pointeuse_est_expliquee_sans_planter(): void
    {
        Http::fake(['*' => Http::response([], 401)]);

        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('pointeuse_url', 'http://zk.test:8081')
            ->set('pointeuse_utilisateur', 'lecture')
            ->set('pointeuse_mot_de_passe', 'mauvais')
            ->call('testerLaPointeuse')
            ->assertSet('retourPointeuseEnErreur', true)
            ->assertSee('a refusé les identifiants');
    }

    public function test_tester_la_pointeuse_sans_reglage_dit_ce_qui_manque(): void
    {
        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->call('testerLaPointeuse')
            ->assertSet('retourPointeuseEnErreur', true)
            ->assertSee("n'est pas configurée");
    }

    public function test_les_reglages_de_la_messagerie_s_enregistrent_avec_un_mot_de_passe_chiffre(): void
    {
        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('courriel_serveur', 'smtp.anefip.test')
            ->set('courriel_port', '587')
            ->set('courriel_utilisateur', 'rh@anefip.test')
            ->set('courriel_mot_de_passe', 'mot-de-passe-smtp')
            ->set('courriel_expediteur_adresse', 'rh@anefip.test')
            ->set('courriel_expediteur_nom', 'ANEFIP RH')
            ->call('enregistrerLaMessagerie')
            ->assertHasNoErrors()
            ->assertSet('courriel_mot_de_passe', '');

        $parametres = ParametresApplication::courants()->fresh();

        $this->assertSame('smtp.anefip.test', $parametres->courriel_serveur);
        $this->assertSame(587, $parametres->courriel_port);
        $this->assertSame('mot-de-passe-smtp', $parametres->courriel_mot_de_passe);
        $this->assertSame('ANEFIP RH', $parametres->courriel_expediteur_nom);
    }

    public function test_les_reglages_de_la_messagerie_sont_controles(): void
    {
        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('courriel_serveur', 'smtp.anefip.test')
            ->set('courriel_port', '70000')
            ->set('courriel_expediteur_adresse', 'pas-un-courriel')
            ->call('enregistrerLaMessagerie')
            ->assertHasErrors(['courriel_port', 'courriel_expediteur_adresse']);
    }

    public function test_un_courriel_de_test_part_vers_l_adresse_de_l_administrateur(): void
    {
        Mail::fake();

        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('courriel_serveur', 'smtp.anefip.test')
            ->set('courriel_port', '587')
            ->set('courriel_expediteur_adresse', 'rh@anefip.test')
            ->call('envoyerUnCourrielDeTest')
            ->assertSet('retourMessagerieEnErreur', false)
            ->assertSee('Courriel de test envoyé à '.$this->admin->email);

        Mail::assertSent(MessageDeTest::class, fn (MessageDeTest $courriel) => $courriel->hasTo($this->admin->email));
    }

    public function test_un_serveur_de_messagerie_injoignable_est_signale_sans_planter(): void
    {
        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('courriel_serveur', '127.0.0.1')
            ->set('courriel_port', '1')
            ->set('courriel_expediteur_adresse', 'rh@anefip.test')
            ->call('envoyerUnCourrielDeTest')
            ->assertSet('retourMessagerieEnErreur', true)
            ->assertSee("Le courriel de test n'a pas pu être envoyé");
    }

    public function test_le_courriel_de_test_exige_un_serveur(): void
    {
        Mail::fake();

        Livewire::actingAs($this->admin)
            ->test(Connexions::class)
            ->set('courriel_serveur', '')
            ->call('envoyerUnCourrielDeTest')
            ->assertHasErrors(['courriel_serveur']);

        Mail::assertNothingSent();
    }
}
