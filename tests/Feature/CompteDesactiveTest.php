<?php

namespace Tests\Feature;

use App\Models\Employe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Désactiver un employé coupe l'accès de son compte, y compris sur une page déjà ouverte : les actions
 * Livewire de cette page passent par le point d'entrée « livewire/update », que la protection de chaque
 * écran ne couvre pas d'elle-même.
 */
class CompteDesactiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_compte_desactive_ne_peut_plus_agir_depuis_une_page_deja_ouverte(): void
    {
        $employeDuCompte = Employe::factory()->create();
        $compte = $this->creerCompteRh();
        $compte->update(['employe_id' => $employeDuCompte->id]);
        $premier = Employe::factory()->create(['actif' => true]);
        $second = Employe::factory()->create(['actif' => true]);

        $page = $this->actingAs($compte)->get(route('employes.index'))->assertOk();
        $instantane = $this->instantane($page->getContent(), 'employe');

        // Tant que le compte est actif, l'action de la page ouverte aboutit.
        $this->appelerLivewire($instantane, 'basculerActivite', [$premier->id])->assertOk();
        $this->assertFalse($premier->fresh()->actif);

        // Une fois la fiche désactivée, la même page ne peut plus rien faire.
        $employeDuCompte->update(['actif' => false]);
        // Dans l'application, chaque requête relit le compte ; ici, on recharge l'instance que le test garde en mémoire.
        $this->actingAs($compte->fresh());
        $this->appelerLivewire($instantane, 'basculerActivite', [$second->id])->assertRedirect(route('login'));

        $this->assertTrue($second->fresh()->actif);
    }

    public function test_un_compte_desactive_n_ouvre_plus_son_profil(): void
    {
        $employe = Employe::factory()->create(['actif' => false]);
        $compte = User::factory()->create(['employe_id' => $employe->id]);

        $this->actingAs($compte)->get(route('profile'))->assertRedirect(route('login'));
    }

    public function test_un_compte_actif_ouvre_son_profil(): void
    {
        $compte = User::factory()->create(['employe_id' => Employe::factory()->create()->id]);

        $this->actingAs($compte)->get(route('profile'))->assertOk();
    }

    /**
     * Le cliché (« snapshot ») du composant que la page vient d'envoyer au navigateur.
     */
    private function instantane(string $html, string $nomDuComposant): string
    {
        preg_match_all('/wire:snapshot="([^"]*)"/', $html, $trouves);

        foreach ($trouves[1] as $brut) {
            $json = html_entity_decode($brut, ENT_QUOTES | ENT_HTML5);

            if ((json_decode($json, true)['memo']['name'] ?? null) === $nomDuComposant) {
                return $json;
            }
        }

        $this->fail("Composant {$nomDuComposant} introuvable dans la page.");
    }

    /**
     * L'appel que le navigateur envoie quand on clique sur une action de la page.
     *
     * @param  array<int, mixed>  $parametres
     */
    private function appelerLivewire(string $instantane, string $methode, array $parametres): TestResponse
    {
        return $this->postJson(route('default.livewire.update'), [
            'components' => [['snapshot' => $instantane, 'updates' => [], 'calls' => [['path' => '', 'method' => $methode, 'params' => $parametres]]]],
        ], ['X-Livewire' => 'true']);
    }
}
