<?php

namespace App\Providers;

use App\Http\Middleware\VerifierCompteActif;
use App\Services\CalculJoursOuvres;
use App\Services\Parametres\ConfigurationDesConnexions;
use App\Services\Pointages\Synchronisation\ClientBioTime;
use App\Services\Pointages\Synchronisation\SourcePointeuse;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Le calendrier des jours ouvrés lit les paramètres et les jours fériés :
        // une seule instance par requête suffit.
        $this->app->scoped(CalculJoursOuvres::class, fn () => new CalculJoursOuvres);

        // D'où viennent les pointages de la synchronisation automatique : l'API de ZKBio Time / BioTime.
        $this->app->bind(SourcePointeuse::class, ClientBioTime::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Les actions d'une page Livewire déjà ouverte passent par « livewire/update », qui ne rejoue que les
        // middlewares déclarés ici : sans celui-ci, un compte dont l'employé vient d'être désactivé garderait la
        // main sur sa page jusqu'au prochain chargement complet.
        Livewire::addPersistentMiddleware([VerifierCompteActif::class]);

        // La pointeuse et la messagerie saisies dans l'écran Connexions priment sur le fichier .env.
        $this->app->make(ConfigurationDesConnexions::class)->appliquerDepuisLaBase();
    }
}
