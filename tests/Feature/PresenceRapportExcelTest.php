<?php

namespace Tests\Feature;

use App\Livewire\Presence\Rapport;
use App\Models\Antenne;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\Pointage;
use App\Models\User;
use App\Services\LecteurClasseurXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Export Excel du rapport de présence : les mêmes filtres et le même périmètre que la page, la
 * grille jour par jour complète, et une feuille de synthèse.
 */
class PresenceRapportExcelTest extends TestCase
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

    public function test_le_manager_telecharge_le_classeur_de_son_perimetre(): void
    {
        $reponse = $this->actingAs($this->compteManager)
            ->get(route('presence.rapport.xlsx', ['du' => '2026-09-13', 'au' => '2026-09-16']))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertStringContainsString('rapport-presence-2026-09-13-2026-09-16.xlsx', $reponse->headers->get('content-disposition'));
    }

    public function test_la_feuille_donne_une_ligne_par_employe_avec_un_statut_par_jour_et_les_totaux(): void
    {
        $lignes = $this->lignesDuClasseur(['du' => '2026-09-13', 'au' => '2026-09-19']);

        $this->assertSame(
            ['Employé', 'Département', 'Antenne', '13/09', '14/09', '15/09', '16/09', '17/09', '18/09', '19/09', 'Présences', 'Retards', 'Absences', 'Absences justifiées', 'Congés', 'Mises à pied'],
            $lignes[0],
        );

        // Présent le 13, en retard le 14, aucune donnée le 15, en cours le 16, à venir le 17,
        // et weekend (vendredi, samedi) laissé vide.
        $this->assertSame(
            ['Moussa Demandeur', 'Comptabilité', 'Sans antenne', 'P', 'R', '?', 'E', '–', '', '', '2', '1', '0', '0', '0', '0'],
            $lignes[1],
        );
        $this->assertCount(2, $lignes);
    }

    public function test_le_classeur_applique_la_recherche_et_le_filtre_de_la_page(): void
    {
        $awa = Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Comptable', 'departement_id' => $this->employe->departement_id, 'date_embauche' => '2026-01-05']);
        Pointage::factory()->for($awa)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);
        Pointage::factory()->for($awa)->create(['date' => '2026-09-14', 'heure_arrivee' => '08:00:00']);

        $this->assertSame(['Awa Comptable'], array_column(array_slice($this->lignesDuClasseur(['du' => '2026-09-13', 'au' => '2026-09-16', 'q' => 'awa']), 1), 0));
        // Moussa a un retard le 14 : il reste avec le filtre des anomalies, Awa non.
        $this->assertSame(['Moussa Demandeur'], array_column(array_slice($this->lignesDuClasseur(['du' => '2026-09-13', 'au' => '2026-09-16', 'filtre' => 'anomalies']), 1), 0));
    }

    public function test_le_classeur_donne_l_antenne_de_chaque_employe_et_applique_le_filtre_de_la_page(): void
    {
        $dikhil = Antenne::factory()->create(['nom' => 'Antenne de Dikhil']);
        $this->employe->update(['antenne_id' => $dikhil->id]);
        Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Siege', 'departement_id' => $this->employe->departement_id, 'date_embauche' => '2026-01-05']);

        $tous = $this->lignesDuClasseur(['du' => '2026-09-13', 'au' => '2026-09-16']);
        $this->assertSame(
            ['Awa Siege' => 'Sans antenne', 'Moussa Demandeur' => 'Antenne de Dikhil'],
            array_column(array_slice($tous, 1), 2, 0),
        );

        $dikhilSeule = $this->lignesDuClasseur(['du' => '2026-09-13', 'au' => '2026-09-16', 'antenne' => (string) $dikhil->id]);
        $this->assertSame(['Moussa Demandeur'], array_column(array_slice($dikhilSeule, 1), 0));
    }

    public function test_une_periode_longue_garde_la_grille_complete(): void
    {
        $lignes = $this->lignesDuClasseur(['du' => '2026-07-01', 'au' => '2026-09-16']);

        // 78 jours : trois colonnes d'identité, 78 jours, six totaux.
        $this->assertCount(3 + 78 + 6, $lignes[0]);
        $this->assertSame('01/07', $lignes[0][3]);
        $this->assertCount(3 + 78 + 6, $lignes[1]);
    }

    public function test_la_page_propose_l_export_excel_avec_ses_filtres(): void
    {
        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->set('date_debut', '2026-09-01')
            ->set('date_fin', '2026-09-16')
            ->assertSee('Exporter en Excel')
            ->assertSee(route('presence.rapport.xlsx', ['du' => '2026-09-01', 'au' => '2026-09-16', 'departement' => $this->employe->departement_id]))
            ->set('date_fin', '2026-08-01')
            ->assertDontSee('Exporter en Excel');
    }

    public function test_l_export_est_reserve_a_ceux_qui_consultent_la_presence_et_exige_une_periode_valide(): void
    {
        $url = route('presence.rapport.xlsx', ['du' => '2026-09-13', 'au' => '2026-09-16']);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        $this->actingAs($this->compteManager)->from('/presence/rapport')
            ->get(route('presence.rapport.xlsx', ['du' => '2026-09-16', 'au' => '2026-09-13']))
            ->assertSessionHasErrors('au');

        $this->actingAs($this->compteManager)->from('/presence/rapport')
            ->get(route('presence.rapport.xlsx', ['du' => '2026-01-01', 'au' => '2026-09-16']))
            ->assertSessionHasErrors('au');
    }

    /**
     * Lignes de la première feuille du classeur téléchargé.
     *
     * @param  array<string, string>  $parametres
     * @return array<int, array<int, string>>
     */
    private function lignesDuClasseur(array $parametres): array
    {
        $reponse = $this->actingAs($this->compteManager)->get(route('presence.rapport.xlsx', $parametres))->assertOk();

        $chemin = tempnam(sys_get_temp_dir(), 'rapport');
        file_put_contents($chemin, $reponse->getContent());

        try {
            return (new LecteurClasseurXlsx)->lignes($chemin);
        } finally {
            unlink($chemin);
        }
    }
}
