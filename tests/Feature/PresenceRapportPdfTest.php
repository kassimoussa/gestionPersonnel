<?php

namespace Tests\Feature;

use App\Livewire\Presence\Rapport;
use App\Models\Antenne;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\Pointage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Export PDF du rapport de présence : les mêmes filtres, le même périmètre que la page.
 */
class PresenceRapportPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $compteManager;

    private Employe $employe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-16 12:00:00');

        $manager = Employe::factory()->create();
        $departement = Departement::factory()->create(['nom' => 'Comptabilité', 'responsable_id' => $manager->id]);
        $this->employe = Employe::factory()->create([
            'prenom' => 'Moussa', 'nom' => 'Demandeur', 'departement_id' => $departement->id, 'date_embauche' => '2026-01-05',
        ]);
        Employe::factory()->create([
            'prenom' => 'Hodan', 'nom' => 'Ailleurs', 'departement_id' => Departement::factory()->create(['nom' => 'Logistique'])->id,
        ]);
        $this->compteManager = User::factory()->create(['employe_id' => $manager->id]);

        Pointage::factory()->for($this->employe)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);
        Pointage::factory()->for($this->employe)->enRetard()->create(['date' => '2026-09-14']);
    }

    public function test_le_manager_telecharge_le_rapport_de_son_perimetre(): void
    {
        $this->actingAs($this->compteManager)
            ->get(route('presence.rapport.pdf', ['du' => '2026-09-13', 'au' => '2026-09-16']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_le_pdf_reprend_la_periode_le_perimetre_et_la_synthese(): void
    {
        $html = $this->htmlDuRapport(['du' => '2026-09-13', 'au' => '2026-09-16']);

        foreach (['Rapport de présence', 'du 13/09/2026 au 16/09/2026', 'Moussa Demandeur', 'Taux de présence', 'Retards', 'Absences non justifiées', 'Prés.', 'Cong.'] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }

        // Le manager ne voit que son département, comme sur la page.
        $this->assertStringNotContainsString('Hodan Ailleurs', $html);
        // La légende décrit chaque statut.
        $this->assertStringContainsString('Aucune donnée (aucun pointage importé ce jour-là)', $html);
    }

    public function test_le_pdf_applique_la_recherche_et_le_filtre_de_la_page(): void
    {
        $awa = Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Comptable', 'departement_id' => $this->employe->departement_id, 'date_embauche' => '2026-01-05']);
        Pointage::factory()->for($awa)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);
        Pointage::factory()->for($awa)->create(['date' => '2026-09-14', 'heure_arrivee' => '08:00:00']);

        $html = $this->htmlDuRapport(['du' => '2026-09-13', 'au' => '2026-09-16', 'q' => 'awa']);
        $this->assertStringContainsString('Awa Comptable', $html);
        $this->assertStringNotContainsString('Moussa Demandeur', $html);

        // Moussa a un retard le 14 : il reste avec le filtre des anomalies, Awa non.
        $html = $this->htmlDuRapport(['du' => '2026-09-13', 'au' => '2026-09-16', 'filtre' => 'anomalies']);
        $this->assertStringContainsString('Moussa Demandeur', $html);
        $this->assertStringNotContainsString('Awa Comptable', $html);
    }

    public function test_le_pdf_indique_l_antenne_de_chaque_employe_et_applique_le_filtre_de_la_page(): void
    {
        $dikhil = Antenne::factory()->create(['nom' => 'Antenne de Dikhil']);
        $this->employe->update(['antenne_id' => $dikhil->id]);
        Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Siege', 'departement_id' => $this->employe->departement_id]);

        $html = $this->htmlDuRapport(['du' => '2026-09-13', 'au' => '2026-09-16']);
        $this->assertStringContainsString('Awa Siege', $html);
        $this->assertStringContainsString('Moussa Demandeur', $html);
        $this->assertStringContainsString('Antenne de Dikhil', $html);

        $html = $this->htmlDuRapport(['du' => '2026-09-13', 'au' => '2026-09-16', 'antenne' => (string) $dikhil->id]);
        $this->assertStringContainsString('Moussa Demandeur', $html);
        $this->assertStringNotContainsString('Awa Siege', $html);
        // Le filtre est rappelé en tête du document, comme la recherche.
        $this->assertStringContainsString('antenne « Antenne de Dikhil »', $html);
    }

    public function test_au_dela_de_31_jours_le_pdf_n_imprime_que_les_totaux(): void
    {
        $court = $this->htmlDuRapport(['du' => '2026-09-01', 'au' => '2026-09-16']);
        $this->assertStringContainsString('<th class="jour', $court);
        $this->assertStringNotContainsString("Le détail par jour n'est pas imprimé", $court);

        $long = $this->htmlDuRapport(['du' => '2026-07-01', 'au' => '2026-09-16']);
        $this->assertStringContainsString('Moussa Demandeur', $long);
        $this->assertStringContainsString("Le détail par jour n'est pas imprimé", $long);
        $this->assertStringNotContainsString('<th class="jour', $long);
    }

    public function test_un_effectif_trop_important_ne_fait_imprimer_que_les_totaux(): void
    {
        // 260 employés sur 31 jours : plus de 8 000 cellules, trop lourd pour le moteur PDF.
        Employe::factory()->count(260)->create(['departement_id' => $this->employe->departement_id]);

        $html = $this->htmlDuRapport(['du' => '2026-08-17', 'au' => '2026-09-16']);

        $this->assertStringContainsString("Le détail par jour n'est pas imprimé", $html);
        $this->assertStringNotContainsString('<th class="jour', $html);
        $this->assertStringContainsString('Moussa Demandeur', $html);
    }

    public function test_l_export_est_reserve_a_ceux_qui_consultent_la_presence_et_exige_une_periode_valide(): void
    {
        $url = route('presence.rapport.pdf', ['du' => '2026-09-13', 'au' => '2026-09-16']);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        $this->actingAs($this->compteManager)
            ->from('/presence/rapport')
            ->get(route('presence.rapport.pdf', ['du' => '2026-09-16', 'au' => '2026-09-13']))
            ->assertSessionHasErrors('au');

        $this->actingAs($this->compteManager)
            ->from('/presence/rapport')
            ->get(route('presence.rapport.pdf', ['du' => '2026-01-01', 'au' => '2026-09-16']))
            ->assertSessionHasErrors('au');

        $this->actingAs($this->compteManager)
            ->from('/presence/rapport')
            ->get(route('presence.rapport.pdf'))
            ->assertSessionHasErrors(['du', 'au']);
    }

    public function test_la_page_propose_l_export_avec_ses_filtres(): void
    {
        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->set('date_debut', '2026-09-01')
            ->set('date_fin', '2026-09-16')
            ->set('recherche', 'Moussa')
            ->assertSee('Exporter en PDF')
            ->assertSee(route('presence.rapport.pdf', ['du' => '2026-09-01', 'au' => '2026-09-16', 'departement' => $this->employe->departement_id, 'q' => 'Moussa']))
            ->set('date_fin', '2026-08-01')
            ->assertDontSee('Exporter en PDF');
    }

    /**
     * @param  array<string, string>  $parametres
     */
    private function htmlDuRapport(array $parametres): string
    {
        return $this->htmlDuPdf('presence.rapport-pdf', route('presence.rapport.pdf', $parametres), $this->compteManager);
    }
}
