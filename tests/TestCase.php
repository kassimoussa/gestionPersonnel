<?php

namespace Tests;

use App\Enums\Droit;
use App\Enums\ProfilDroits;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\ParametresApplication;
use App\Models\Pointage;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\View;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Les tests ne dépendent pas de l'environnement du conteneur : la synchronisation de la pointeuse est
        // désactivée et sans adresse ni compte, et les tests qui la concernent les renseignent eux-mêmes.
        config([
            'pointeuse.synchronisation.active' => false,
            'pointeuse.synchronisation.url' => null,
            'pointeuse.synchronisation.utilisateur' => null,
            'pointeuse.synchronisation.mot_de_passe' => null,
        ]);
    }

    /**
     * Garde-fou : RefreshDatabase efface la base. Les tests ne tournent que sur une base en mémoire, jamais
     * sur la base de travail (MySQL) ni sur la base de démonstration, même quand l'environnement du
     * conteneur les désigne (mode démonstration : variables DB_* déjà définies, que phpunit.xml n'écrase pas).
     * Pour lancer les tests dans ce cas :
     * docker compose exec -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: app php artisan test.
     *
     * Le framework déclare cette méthode sans type de retour : elle ne peut pas en porter un ici.
     *
     * @return array<class-string, class-string>
     */
    protected function setUpTraits()
    {
        $connexion = config('database.default');

        if (config("database.connections.{$connexion}.database") !== ':memory:') {
            throw new RuntimeException("Les tests effaceraient la base « {$connexion} » : ils ne tournent que sur une base en mémoire (DB_CONNECTION=sqlite, DB_DATABASE=:memory:).");
        }

        return parent::setUpTraits();
    }

    /**
     * Compte administrateur de l'application : il a tous les droits et il est
     * le seul à pouvoir en attribuer.
     */
    protected function creerCompteAdmin(): User
    {
        Role::findOrCreate(User::ROLE_ADMIN, 'web');

        $admin = User::factory()->create();
        $admin->assignRole(User::ROLE_ADMIN);

        return $admin;
    }

    /**
     * Compte du service du personnel : dossiers, contrats, présence, congés
     * et préparation de la paie (profil « Service du personnel »).
     */
    protected function creerCompteRh(): User
    {
        return $this->creerCompteAvecDroits(...ProfilDroits::Rh->droits());
    }

    /**
     * Compte portant exactement les droits demandés.
     */
    protected function creerCompteAvecDroits(Droit ...$droits): User
    {
        $compte = User::factory()->create();

        foreach ($droits as $droit) {
            Permission::findOrCreate($droit->value, 'web');
        }

        $compte->syncPermissions(array_map(fn (Droit $droit) => $droit->value, $droits));

        return $compte;
    }

    /**
     * Un collègue a un pointage importé de la pointeuse ces jours-là : le rapport de présence sait
     * alors que les pointages du jour ont été chargés, et l'absence d'un employé s'en déduit.
     */
    protected function enregistrerLesPointagesDuJour(string ...$dates): void
    {
        $collegue = Employe::factory()->create();

        foreach ($dates as $date) {
            Pointage::factory()->for($collegue)->create(['date' => $date, 'heure_arrivee' => '08:00:00']);
        }
    }

    /**
     * Le PDF est produit à partir d'une vue : on capte les données que le contrôleur lui
     * transmet pendant la requête et on en rend le HTML, pour lire ce que le document contient.
     */
    protected function htmlDuPdf(string $vue, string $url, User $compte): string
    {
        $donnees = [];
        View::composer($vue, function ($vueCourante) use (&$donnees): void {
            $donnees = $vueCourante->getData();
        });

        $this->actingAs($compte)->get($url)->assertOk();

        return view($vue, $donnees)->render();
    }

    /**
     * Compte du directeur général : responsable de l'unité Direction générale désignée
     * dans les paramètres (créée si besoin), et rattaché à cette unité.
     *
     * @param  array<string, mixed>  $attributsEmploye
     */
    protected function creerCompteDg(array $attributsEmploye = []): User
    {
        $parametres = ParametresApplication::courants();

        $direction = $parametres->directionGenerale
            ?? Departement::factory()->create(['nom' => 'Direction générale']);

        $employe = Employe::factory()->create([
            'prenom' => 'Directeur',
            'nom' => 'Général',
            'poste' => 'Directeur général',
            'departement_id' => $direction->id,
            ...$attributsEmploye,
        ]);

        $direction->update(['responsable_id' => $employe->id]);
        $parametres->update(['direction_generale_id' => $direction->id]);

        return User::factory()->create(['employe_id' => $employe->id]);
    }
}
