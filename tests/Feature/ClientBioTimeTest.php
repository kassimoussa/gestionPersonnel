<?php

namespace Tests\Feature;

use App\Services\Pointages\Synchronisation\ClientBioTime;
use App\Services\Pointages\Synchronisation\ErreurPointeuse;
use App\Services\Pointages\Synchronisation\SourcePointeuse;
use App\Services\Pointages\Synchronisation\SynchroniseurPointeuse;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Le client de l'API de ZKBio Time / BioTime : authentification par jeton, lecture paginée des passages de badge.
 * Les réponses simulées suivent le format décrit dans le manuel de l'API BioTime (clés « data » ou « results »,
 * « emp_code » et « punch_time »).
 */
class ClientBioTimeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['pointeuse.synchronisation' => [
            'active' => true,
            'url' => 'http://zk.test:8081',
            'utilisateur' => 'lecture',
            'mot_de_passe' => 'secret',
            'verifier_ssl' => true,
            'fuseau' => null,
            'delai_http_secondes' => 5,
        ]]);
        Cache::flush();
    }

    private function periode(): array
    {
        return [CarbonImmutable::parse('2026-11-18 00:00:00'), CarbonImmutable::parse('2026-11-18 10:30:00')];
    }

    public function test_la_source_de_pointages_par_defaut_est_le_client_biotime(): void
    {
        $this->assertInstanceOf(ClientBioTime::class, app(SourcePointeuse::class));
        $this->assertInstanceOf(SynchroniseurPointeuse::class, app(SynchroniseurPointeuse::class));
    }

    public function test_il_s_authentifie_puis_lit_les_passages_de_la_periode(): void
    {
        Http::fake([
            'zk.test:8081/jwt-api-token-auth/' => Http::response(['token' => 'jeton-1']),
            'zk.test:8081/iclock/api/transactions/*' => Http::response([
                'count' => 2, 'next' => null, 'previous' => null, 'code' => 0, 'msg' => 'success',
                'data' => [
                    ['emp_code' => '1001', 'punch_time' => '2026-11-18 07:58:12', 'punch_state' => '0'],
                    ['emp_code' => 1002, 'punch_time' => '2026-11-18 08:05:00', 'punch_state' => '0'],
                ],
            ]),
        ]);

        $passages = app(ClientBioTime::class)->pointagesEntre(...$this->periode());

        $this->assertCount(2, $passages);
        $this->assertSame(['1001', '2026-11-18 07:58:12'], [$passages[0]->matricule, $passages[0]->moment->format('Y-m-d H:i:s')]);
        $this->assertSame('1002', $passages[1]->matricule);

        Http::assertSent(fn (Request $requete) => $requete->url() === 'http://zk.test:8081/jwt-api-token-auth/'
            && $requete->method() === 'POST'
            && $requete['username'] === 'lecture'
            && $requete['password'] === 'secret');
        Http::assertSent(fn (Request $requete) => str_starts_with($requete->url(), 'http://zk.test:8081/iclock/api/transactions/')
            && $requete->hasHeader('Authorization', 'JWT jeton-1')
            && $requete['start_time'] === '2026-11-18 00:00:00'
            && $requete['end_time'] === '2026-11-18 10:30:00');
    }

    public function test_il_suit_les_pages_jusqu_a_la_derniere(): void
    {
        Http::fake([
            'zk.test:8081/jwt-api-token-auth/' => Http::response(['token' => 'jeton']),
            'zk.test:8081/iclock/api/transactions/*' => Http::sequence()
                ->push(['next' => 'http://zk.test:8081/iclock/api/transactions/?page=2', 'data' => [['emp_code' => '1', 'punch_time' => '2026-11-18 07:00:00']]])
                ->push(['next' => null, 'data' => [['emp_code' => '2', 'punch_time' => '2026-11-18 07:05:00']]]),
        ]);

        $passages = app(ClientBioTime::class)->pointagesEntre(...$this->periode());

        $this->assertSame(['1', '2'], array_map(fn ($passage) => $passage->matricule, $passages));
        Http::assertSent(fn (Request $requete) => str_contains($requete->url(), 'transactions') && (int) ($requete['page'] ?? 0) === 2);
    }

    public function test_il_accepte_la_cle_results_a_la_place_de_data(): void
    {
        Http::fake([
            'zk.test:8081/jwt-api-token-auth/' => Http::response(['token' => 'jeton']),
            'zk.test:8081/iclock/api/transactions/*' => Http::response(['next' => null, 'results' => [['emp_code' => '7', 'punch_time' => '2026-11-18 07:30:00']]]),
        ]);

        $this->assertSame(['7'], array_map(fn ($passage) => $passage->matricule, app(ClientBioTime::class)->pointagesEntre(...$this->periode())));
    }

    public function test_il_trie_les_passages_du_plus_ancien_au_plus_recent(): void
    {
        Http::fake([
            'zk.test:8081/jwt-api-token-auth/' => Http::response(['token' => 'jeton']),
            'zk.test:8081/iclock/api/transactions/*' => Http::response(['next' => null, 'data' => [
                ['emp_code' => '1', 'punch_time' => '2026-11-18 09:00:00'],
                ['emp_code' => '1', 'punch_time' => '2026-11-18 07:00:00'],
            ]]),
        ]);

        $heures = array_map(fn ($passage) => $passage->moment->format('H:i'), app(ClientBioTime::class)->pointagesEntre(...$this->periode()));

        $this->assertSame(['07:00', '09:00'], $heures);
    }

    public function test_le_jeton_est_reutilise_d_un_appel_a_l_autre(): void
    {
        Http::fake([
            'zk.test:8081/jwt-api-token-auth/' => Http::response(['token' => 'jeton']),
            'zk.test:8081/iclock/api/transactions/*' => Http::response(['next' => null, 'data' => []]),
        ]);

        app(ClientBioTime::class)->pointagesEntre(...$this->periode());
        app(ClientBioTime::class)->pointagesEntre(...$this->periode());

        Http::assertSentCount(3); // une authentification, deux lectures
    }

    public function test_un_jeton_expire_est_renouvele_une_seule_fois(): void
    {
        Http::fake([
            'zk.test:8081/jwt-api-token-auth/' => Http::sequence()->push(['token' => 'ancien'])->push(['token' => 'neuf']),
            'zk.test:8081/iclock/api/transactions/*' => Http::sequence()
                ->push(['detail' => 'Token expired'], 401)
                ->push(['next' => null, 'data' => [['emp_code' => '1', 'punch_time' => '2026-11-18 07:00:00']]]),
        ]);

        $passages = app(ClientBioTime::class)->pointagesEntre(...$this->periode());

        $this->assertCount(1, $passages);
        Http::assertSent(fn (Request $requete) => $requete->hasHeader('Authorization', 'JWT neuf'));
    }

    public function test_des_identifiants_refuses_donnent_un_message_clair(): void
    {
        Http::fake(['zk.test:8081/jwt-api-token-auth/' => Http::response(['non_field_errors' => ['Unable to log in']], 400)]);

        $this->expectException(ErreurPointeuse::class);
        $this->expectExceptionMessage('identifiants');

        app(ClientBioTime::class)->pointagesEntre(...$this->periode());
    }

    public function test_un_serveur_injoignable_donne_un_message_clair(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7'));

        $this->expectException(ErreurPointeuse::class);
        $this->expectExceptionMessage('joignable');

        app(ClientBioTime::class)->pointagesEntre(...$this->periode());
    }

    public function test_une_reponse_qui_ne_ressemble_pas_a_l_api_est_signalee(): void
    {
        Http::fake([
            'zk.test:8081/jwt-api-token-auth/' => Http::response(['token' => 'jeton']),
            'zk.test:8081/iclock/api/transactions/*' => Http::response(['bonjour' => 'monde']),
        ]);

        $this->expectException(ErreurPointeuse::class);
        $this->expectExceptionMessage('inattendue');

        app(ClientBioTime::class)->pointagesEntre(...$this->periode());
    }

    public function test_des_passages_sans_matricule_ni_heure_signalent_un_format_inattendu(): void
    {
        Http::fake([
            'zk.test:8081/jwt-api-token-auth/' => Http::response(['token' => 'jeton']),
            'zk.test:8081/iclock/api/transactions/*' => Http::response(['next' => null, 'data' => [['employee' => '1', 'time' => '07:00']]]),
        ]);

        $this->expectException(ErreurPointeuse::class);
        $this->expectExceptionMessage('emp_code');

        app(ClientBioTime::class)->pointagesEntre(...$this->periode());
    }

    public function test_sans_adresse_la_synchronisation_est_signalee_non_configuree(): void
    {
        config(['pointeuse.synchronisation.url' => null]);
        Http::fake();

        $this->expectException(ErreurPointeuse::class);
        $this->expectExceptionMessage('configurée');

        app(ClientBioTime::class)->pointagesEntre(...$this->periode());
    }
}
