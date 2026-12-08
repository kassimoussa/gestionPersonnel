<?php

namespace Tests\Feature;

use App\Enums\TypeConge;
use App\Livewire\Employe\Index;
use App\Models\Antenne;
use App\Models\Conge;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\SoldeCongeAnnuel;
use App\Models\User;
use App\Services\Conges\SoldesDeConges;
use App\Services\LecteurClasseurXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * Export Excel de la liste des employés avec leur solde de congé annuel : une ligne par employé, le report des
 * années précédentes, les jours acquis et pris de l'année, le solde restant et celui qui reste disponible.
 */
class SoldesCongesExcelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-17 10:00:00');
    }

    public function test_le_service_du_personnel_telecharge_le_classeur_des_soldes(): void
    {
        $reponse = $this->actingAs($this->creerCompteRh())
            ->get(route('employes.soldes-conges.xlsx'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertStringContainsString('soldes-conges-2026-11-17.xlsx', $reponse->headers->get('content-disposition'));
    }

    public function test_la_feuille_donne_une_ligne_par_employe_avec_ses_soldes(): void
    {
        $this->employeAvecDesSoldes(['prenom' => 'Awa', 'nom' => 'Alpha', 'matricule' => 'ANF-0001']);
        Employe::factory()->create(['prenom' => 'Zahra', 'nom' => 'Zebre', 'matricule' => 'ANF-0002']);

        $lignes = $this->lignesDuClasseur();

        $this->assertSame(
            ['Matricule', 'Employé', 'Département', 'Antenne', 'Statut', 'Report', 'Acquis 2026', 'Pris 2026', 'Solde restant', 'En attente', 'Disponible'],
            $lignes[0],
        );
        // Awa : 30 acquis en 2025 moins 10 pris = 20 reportés ; 25 acquis et 5 pris en 2026 ; 3 jours en attente de signature.
        $this->assertSame(
            [
                ['ANF-0001', 'Awa Alpha', 'Sans département', 'Sans antenne', 'Actif', '20', '25', '5', '40', '3', '37'],
                ['ANF-0002', 'Zahra Zebre', 'Sans département', 'Sans antenne', 'Actif', '0', '0', '0', '0', '0', '0'],
            ],
            array_slice($lignes, 1),
        );
    }

    public function test_les_lignes_suivent_l_ordre_de_la_page_des_employes_prenom_puis_nom(): void
    {
        Employe::factory()->create(['prenom' => 'Zahra', 'nom' => 'Abdi']);
        Employe::factory()->create(['prenom' => 'Ali', 'nom' => 'Zeid']);

        $employes = array_column(array_slice($this->lignesDuClasseur(), 1), 1);

        $this->assertSame(['Ali Zeid', 'Zahra Abdi'], $employes);
    }

    public function test_les_soldes_calcules_en_une_fois_sont_ceux_de_la_fiche_de_chaque_employe(): void
    {
        $employes = collect([
            $this->employeAvecDesSoldes(['nom' => 'Premier']),
            $this->employeAvecDesSoldes(['nom' => 'Deuxieme']),
            Employe::factory()->create(['nom' => 'Sans solde']),
        ]);
        // Un reliquat de plusieurs années et des jours décimaux.
        SoldeCongeAnnuel::factory()->for($employes[1])->create(['annee' => 2024, 'jours_acquis' => 22.5]);
        Conge::factory()->for($employes[1])->acte()->create(['date_debut' => '2024-06-03', 'date_fin' => '2024-06-07', 'nombre_jours' => 4.5]);

        $soldes = app(SoldesDeConges::class)->pourEmployes($employes, 2026);

        foreach ($employes as $employe) {
            $this->assertEqualsWithDelta(
                [
                    'reporte' => $employe->joursCongeReportes(2026),
                    'acquis' => $employe->joursCongeAcquis(2026),
                    'approuves' => $employe->joursCongeAnnuelApprouves(2026),
                    'restant' => $employe->soldeCongeRestant(2026),
                    'enAttente' => $employe->joursCongeAnnuelEnAttente(2026, true),
                    'disponible' => $employe->soldeCongeDisponible(2026),
                ],
                $soldes[$employe->id],
                0.001,
                "Solde de {$employe->nom}",
            );
        }
    }

    public function test_les_soldes_se_calculent_en_un_nombre_de_requetes_independant_de_l_effectif(): void
    {
        $employes = collect(range(1, 12))->map(fn (int $rang) => $this->employeAvecDesSoldes(['nom' => "Employe {$rang}"]));

        DB::enableQueryLog();
        app(SoldesDeConges::class)->pourEmployes($employes, 2026);

        $this->assertLessThanOrEqual(3, count(DB::getQueryLog()));
    }

    public function test_le_classeur_applique_la_recherche_le_statut_et_l_antenne_de_la_liste(): void
    {
        $dikhil = Antenne::factory()->create();
        $this->employeAvecDesSoldes(['prenom' => 'Awa', 'nom' => 'Alpha', 'antenne_id' => $dikhil->id]);
        Employe::factory()->create(['prenom' => 'Idil', 'nom' => 'Beta']);
        Employe::factory()->inactif()->create(['prenom' => 'Hodan', 'nom' => 'Gamma']);

        $noms = fn (array $parametres) => array_column(array_slice($this->lignesDuClasseur($parametres), 1), 1);

        $this->assertSame(['Awa Alpha', 'Hodan Gamma', 'Idil Beta'], $noms([]));
        $this->assertSame(['Idil Beta'], $noms(['q' => 'idil']));
        $this->assertSame(['Awa Alpha', 'Idil Beta'], $noms(['statut' => 'actifs']));
        $this->assertSame(['Hodan Gamma'], $noms(['statut' => 'inactifs']));
        $this->assertSame(['Awa Alpha'], $noms(['antenne' => (string) $dikhil->id]));
        $this->assertSame(['Hodan Gamma', 'Idil Beta'], $noms(['antenne' => 'aucune']));
        // Un employé sorti est identifié dans le classeur.
        $this->assertSame('Inactif', $this->lignesDuClasseur(['statut' => 'inactifs'])[1][4]);
    }

    public function test_un_manager_n_exporte_que_son_equipe(): void
    {
        $manager = Employe::factory()->create();
        $departement = Departement::factory()->create(['responsable_id' => $manager->id]);
        Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Equipe', 'departement_id' => $departement->id]);
        Employe::factory()->create(['prenom' => 'Idil', 'nom' => 'Horsequipe']);

        $reponse = $this->actingAs(User::factory()->create(['employe_id' => $manager->id]))
            ->get(route('employes.soldes-conges.xlsx'))
            ->assertOk();

        $this->assertSame(['Awa Equipe'], array_column(array_slice($this->lignesDe($reponse->getContent()), 1), 1));
    }

    public function test_l_export_est_reserve_a_ceux_qui_consultent_les_dossiers(): void
    {
        $url = route('employes.soldes-conges.xlsx');

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($this->creerCompteRh())->get(route('employes.soldes-conges.xlsx', ['statut' => 'nimporte']))->assertSessionHasErrors('statut');
    }

    public function test_la_feuille_d_informations_donne_l_annee_la_date_et_le_sens_des_colonnes(): void
    {
        $texte = $this->textesDuClasseur();

        foreach (['Soldes de congé annuel — 2026', 'au 17/11/2026', 'Report', 'Solde restant', 'En attente', 'Disponible'] as $attendu) {
            $this->assertStringContainsString($attendu, $texte);
        }
    }

    public function test_la_page_des_employes_propose_l_export_avec_ses_filtres(): void
    {
        $dikhil = Antenne::factory()->create();

        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->assertSee('Exporter les soldes de congé')
            ->assertSee(route('employes.soldes-conges.xlsx'))
            ->set('recherche', 'awa')
            ->set('filtreStatut', 'actifs')
            ->set('filtreAntenne', (string) $dikhil->id)
            ->assertSee(route('employes.soldes-conges.xlsx', ['q' => 'awa', 'statut' => 'actifs', 'antenne' => $dikhil->id]));
    }

    /**
     * Un employé avec un report de 2025, des jours acquis et pris en 2026 et une demande en attente de signature.
     *
     * @param  array<string, mixed>  $attributs
     */
    private function employeAvecDesSoldes(array $attributs = []): Employe
    {
        $employe = Employe::factory()->create($attributs);

        SoldeCongeAnnuel::factory()->for($employe)->create(['annee' => 2025, 'jours_acquis' => 30]);
        SoldeCongeAnnuel::factory()->for($employe)->create(['annee' => 2026, 'jours_acquis' => 25]);
        Conge::factory()->for($employe)->acte()->create(['date_debut' => '2025-08-04', 'date_fin' => '2025-08-13', 'nombre_jours' => 10]);
        Conge::factory()->for($employe)->acte()->create(['date_debut' => '2026-03-02', 'date_fin' => '2026-03-06', 'nombre_jours' => 5]);
        Conge::factory()->for($employe)->attestationASigner()->create(['date_debut' => '2026-12-06', 'date_fin' => '2026-12-08', 'nombre_jours' => 3]);
        // Ni un autre type de congé ni une demande refusée ne consomment le solde annuel.
        Conge::factory()->for($employe)->acte()->type(TypeConge::Maladie)->create(['date_debut' => '2026-04-01', 'date_fin' => '2026-04-04', 'nombre_jours' => 4]);
        Conge::factory()->for($employe)->refuse()->create(['date_debut' => '2026-05-04', 'date_fin' => '2026-05-05', 'nombre_jours' => 2]);

        return $employe;
    }

    /**
     * Lignes de la première feuille du classeur téléchargé par le service du personnel.
     *
     * @param  array<string, string>  $parametres
     * @return array<int, array<int, string>>
     */
    private function lignesDuClasseur(array $parametres = []): array
    {
        $reponse = $this->actingAs($this->creerCompteRh())->get(route('employes.soldes-conges.xlsx', $parametres))->assertOk();

        return $this->lignesDe($reponse->getContent());
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function lignesDe(string $contenu): array
    {
        $chemin = tempnam(sys_get_temp_dir(), 'soldes');
        file_put_contents($chemin, $contenu);

        try {
            return (new LecteurClasseurXlsx)->lignes($chemin);
        } finally {
            unlink($chemin);
        }
    }

    /**
     * Tous les textes du classeur téléchargé (feuilles comprises), à la suite.
     */
    private function textesDuClasseur(): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'soldes');
        file_put_contents($chemin, $this->actingAs($this->creerCompteRh())->get(route('employes.soldes-conges.xlsx'))->assertOk()->getContent());
        $archive = new ZipArchive;
        $archive->open($chemin);
        $textes = html_entity_decode(strip_tags(str_replace('</si>', "\n", (string) $archive->getFromName('xl/sharedStrings.xml'))));
        $archive->close();
        unlink($chemin);

        return $textes;
    }
}
