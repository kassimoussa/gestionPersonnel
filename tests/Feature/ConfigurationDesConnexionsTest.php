<?php

namespace Tests\Feature;

use App\Models\ParametresApplication;
use App\Services\Parametres\ConfigurationDesConnexions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Les réglages de la pointeuse et de la messagerie saisis par l'administrateur (écran Connexions) priment sur le
 * fichier .env, qui reste la valeur de départ : un réglage resté vide retombe sur lui.
 */
class ConfigurationDesConnexionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pointeuse.synchronisation.active' => false,
            'pointeuse.synchronisation.url' => 'http://env.test:8081',
            'pointeuse.synchronisation.utilisateur' => 'env-utilisateur',
            'pointeuse.synchronisation.mot_de_passe' => 'env-secret',
            'pointeuse.synchronisation.verifier_ssl' => true,
            'mail.default' => 'array',
            'mail.mailers.smtp.host' => 'env.smtp.test',
            'mail.mailers.smtp.port' => 2525,
            'mail.from.address' => 'env@exemple.test',
        ]);
    }

    private function appliquer(): void
    {
        app(ConfigurationDesConnexions::class)->appliquerLesParametres(ParametresApplication::courants());
    }

    public function test_les_reglages_de_la_pointeuse_enregistres_remplacent_ceux_de_l_environnement(): void
    {
        ParametresApplication::courants()->update([
            'pointeuse_active' => true,
            'pointeuse_url' => 'http://zk.test:8081',
            'pointeuse_utilisateur' => 'lecture',
            'pointeuse_mot_de_passe' => 'mot-de-passe-zk',
            'pointeuse_verifier_ssl' => false,
        ]);

        $this->appliquer();

        $this->assertTrue(config('pointeuse.synchronisation.active'));
        $this->assertSame('http://zk.test:8081', config('pointeuse.synchronisation.url'));
        $this->assertSame('lecture', config('pointeuse.synchronisation.utilisateur'));
        $this->assertSame('mot-de-passe-zk', config('pointeuse.synchronisation.mot_de_passe'));
        $this->assertFalse(config('pointeuse.synchronisation.verifier_ssl'));
    }

    public function test_un_reglage_de_la_pointeuse_reste_vide_retombe_sur_l_environnement(): void
    {
        $this->appliquer();

        $this->assertFalse(config('pointeuse.synchronisation.active'));
        $this->assertSame('http://env.test:8081', config('pointeuse.synchronisation.url'));
        $this->assertSame('env-utilisateur', config('pointeuse.synchronisation.utilisateur'));
        $this->assertSame('env-secret', config('pointeuse.synchronisation.mot_de_passe'));
        $this->assertTrue(config('pointeuse.synchronisation.verifier_ssl'));
    }

    public function test_la_synchronisation_desactivee_dans_l_ecran_l_est_meme_si_l_environnement_l_active(): void
    {
        config(['pointeuse.synchronisation.active' => true]);
        ParametresApplication::courants()->update(['pointeuse_active' => false]);

        $this->appliquer();

        $this->assertFalse(config('pointeuse.synchronisation.active'));
    }

    public function test_les_reglages_de_la_messagerie_enregistres_remplacent_ceux_de_l_environnement(): void
    {
        ParametresApplication::courants()->update([
            'courriel_serveur' => 'smtp.anefip.test',
            'courriel_port' => 465,
            'courriel_utilisateur' => 'rh@anefip.test',
            'courriel_mot_de_passe' => 'mot-de-passe-smtp',
            'courriel_expediteur_adresse' => 'rh@anefip.test',
            'courriel_expediteur_nom' => 'ANEFIP RH',
        ]);

        $this->appliquer();

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.anefip.test', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('rh@anefip.test', config('mail.mailers.smtp.username'));
        $this->assertSame('mot-de-passe-smtp', config('mail.mailers.smtp.password'));
        $this->assertSame('rh@anefip.test', config('mail.from.address'));
        $this->assertSame('ANEFIP RH', config('mail.from.name'));
    }

    public function test_un_serveur_saisi_sans_identifiants_envoie_sans_authentification(): void
    {
        config(['mail.mailers.smtp.username' => 'env-utilisateur', 'mail.mailers.smtp.password' => 'env-secret']);
        ParametresApplication::courants()->update(['courriel_serveur' => 'relais.interne.test', 'courriel_port' => 25]);

        $this->appliquer();

        $this->assertNull(config('mail.mailers.smtp.username'));
        $this->assertNull(config('mail.mailers.smtp.password'));
        $this->assertSame(25, config('mail.mailers.smtp.port'));
    }

    public function test_sans_serveur_saisi_la_messagerie_reste_celle_de_l_environnement(): void
    {
        ParametresApplication::courants()->update(['courriel_expediteur_nom' => 'ANEFIP RH']);

        $this->appliquer();

        $this->assertSame('array', config('mail.default'));
        $this->assertSame('env.smtp.test', config('mail.mailers.smtp.host'));
        $this->assertSame(2525, config('mail.mailers.smtp.port'));
        $this->assertSame('env@exemple.test', config('mail.from.address'));
    }

    public function test_les_mots_de_passe_sont_chiffres_en_base_et_absents_de_la_serialisation(): void
    {
        $parametres = ParametresApplication::courants();
        $parametres->update(['pointeuse_mot_de_passe' => 'secret-zk', 'courriel_mot_de_passe' => 'secret-smtp']);

        $enBase = DB::table('parametres_application')->first();

        $this->assertNotSame('secret-zk', $enBase->pointeuse_mot_de_passe);
        $this->assertNotSame('secret-smtp', $enBase->courriel_mot_de_passe);
        $this->assertSame('secret-zk', Crypt::decryptString($enBase->pointeuse_mot_de_passe));
        $this->assertSame('secret-smtp', Crypt::decryptString($enBase->courriel_mot_de_passe));
        $this->assertArrayNotHasKey('pointeuse_mot_de_passe', $parametres->fresh()->toArray());
        $this->assertArrayNotHasKey('courriel_mot_de_passe', $parametres->fresh()->toArray());
    }

    public function test_au_demarrage_les_reglages_de_la_base_sont_appliques(): void
    {
        ParametresApplication::courants()->update(['pointeuse_url' => 'http://depuis-la-base.test']);

        app(ConfigurationDesConnexions::class)->appliquerDepuisLaBase();

        $this->assertSame('http://depuis-la-base.test', config('pointeuse.synchronisation.url'));
    }

    public function test_le_demarrage_sans_table_des_parametres_ne_plante_pas(): void
    {
        Schema::drop('parametres_application');
        app()->forgetInstance('parametres-application.courants');

        app(ConfigurationDesConnexions::class)->appliquerDepuisLaBase();

        $this->assertSame('http://env.test:8081', config('pointeuse.synchronisation.url'));
    }

    public function test_un_mot_de_passe_illisible_ne_bloque_pas_le_demarrage(): void
    {
        ParametresApplication::courants();
        DB::table('parametres_application')->update(['pointeuse_mot_de_passe' => 'pas-chiffre', 'pointeuse_url' => 'http://zk.test']);
        app()->forgetInstance('parametres-application.courants');

        app(ConfigurationDesConnexions::class)->appliquerDepuisLaBase();

        $this->assertSame('http://zk.test', config('pointeuse.synchronisation.url'));
        $this->assertSame('env-secret', config('pointeuse.synchronisation.mot_de_passe'));
    }
}
