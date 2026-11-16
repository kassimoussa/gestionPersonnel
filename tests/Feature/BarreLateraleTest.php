<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La barre latérale se replie en une colonne d'icônes sur les écrans larges : le bouton, l'état gardé
 * par le navigateur et les infobulles qui remplacent les libellés masqués.
 */
class BarreLateraleTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_barre_laterale_propose_de_se_replier_et_garde_l_etat_du_navigateur(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Réduire le menu')
            ->assertSee('Agrandir le menu')
            // L'état est lu avant l'affichage de la page, pour éviter un saut de mise en page.
            ->assertSee("localStorage.getItem('sidebar-reduite')", false);
    }

    public function test_chaque_lien_porte_une_infobulle_pour_la_colonne_d_icones(): void
    {
        $this->actingAs($this->creerCompteRh())
            ->get(route('dashboard'))
            ->assertSee('title="Tableau de bord"', false)
            ->assertSee('title="Employés"', false)
            ->assertSee('title="Rapport de présence"', false)
            ->assertSee('title="Justificatifs d&#039;absence"', false);
    }

    public function test_le_profil_reste_accessible_depuis_l_avatar_quand_le_nom_est_masque(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertSee('aria-label="Mon profil"', false);
    }
}
