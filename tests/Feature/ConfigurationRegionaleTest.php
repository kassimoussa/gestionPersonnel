<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * L'application tourne à Djibouti (UTC+3) et parle français : la date du jour change à minuit
 * heure locale, et les messages que voit l'utilisateur (validation, connexion, courriels)
 * ne sont pas en anglais.
 */
class ConfigurationRegionaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_application_suit_l_heure_de_djibouti(): void
    {
        // 22 h UTC le 14 septembre : il est déjà 1 h du matin le 15 à Djibouti.
        $this->travelTo(CarbonImmutable::parse('2026-09-14 22:00:00', 'UTC'));

        $this->assertSame('2026-09-15', CarbonImmutable::today()->toDateString());
        $this->assertSame('01:00', now()->format('H:i'));
    }

    public function test_les_dates_s_ecrivent_en_francais_par_defaut(): void
    {
        $this->travelTo('2026-09-14 10:00:00');

        $this->assertSame('septembre', now()->monthName);
    }

    public function test_les_messages_de_validation_sont_en_francais(): void
    {
        $erreurs = Validator::make(
            ['date_debut' => '', 'email' => 'pas-une-adresse', 'password' => 'abc'],
            ['date_debut' => 'required', 'email' => 'email', 'password' => 'min:8'],
        )->errors();

        $this->assertSame('Le champ date de début est obligatoire.', $erreurs->first('date_debut'));
        $this->assertSame('Le champ adresse e-mail doit être une adresse e-mail valide.', $erreurs->first('email'));
        $this->assertSame('Le champ mot de passe doit contenir au moins 8 caractères.', $erreurs->first('password'));
    }

    public function test_une_connexion_refusee_s_explique_en_francais(): void
    {
        $user = User::factory()->create();

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'mauvais-mot-de-passe')
            ->call('login')
            ->assertSee('Ces identifiants ne correspondent à aucun compte.');
    }

    public function test_le_courriel_de_mot_de_passe_oublie_est_en_francais(): void
    {
        $courriel = (new ResetPassword('jeton'))->toMail(User::factory()->create());

        $this->assertSame('Réinitialisation de votre mot de passe', $courriel->subject);
        $this->assertSame('Réinitialiser le mot de passe', $courriel->actionText);
        $this->assertStringContainsString('demande de réinitialisation', $courriel->introLines[0]);
    }
}
