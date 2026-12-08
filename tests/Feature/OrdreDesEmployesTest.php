<?php

namespace Tests\Feature;

use App\Livewire\Comptes\Index as ComptesIndex;
use App\Livewire\Conges\Personnel as CongesPersonnel;
use App\Livewire\Contrat\Index as ContratIndex;
use App\Livewire\Departement\Index as DepartementIndex;
use App\Livewire\Paie\Historique as PaieHistorique;
use App\Livewire\Presence\Justificatifs;
use App\Livewire\Presence\Saisie;
use App\Models\Conge;
use App\Models\Contrat;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\FichePaie;
use App\Models\JustificatifAbsence;
use App\Models\Pointage;
use App\Models\User;
use App\Services\Organigramme\OrganigrammeBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Partout où l'application classe des employés, l'ordre est celui des prénoms (puis des noms) : « Ali Zeid »
 * avant « Zahra Abdi », même si « Abdi » précède « Zeid ». Les noms de l'ANEFIP se lisent prénom en premier.
 */
class OrdreDesEmployesTest extends TestCase
{
    use RefreshDatabase;

    private Employe $zahra;

    private Employe $ali;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-14 10:00:00');

        // Par nom de famille, Zahra (Abdi) passerait avant Ali (Zeid).
        $this->zahra = Employe::factory()->create(['prenom' => 'Zahra', 'nom' => 'Abdi', 'poste' => 'Agent']);
        $this->ali = Employe::factory()->create(['prenom' => 'Ali', 'nom' => 'Zeid', 'poste' => 'Agent']);
    }

    /**
     * Prénoms, dans l'ordre de la liste passée à la vue, des employés rattachés à chaque ligne (par la relation
     * donnée). Lit la liste elle-même : les noms figurent aussi dans les listes déroulantes de la page.
     *
     * @return list<string>
     */
    private function prenomsDeLaListe(mixed $liste, string $relation = 'employe'): array
    {
        $lignes = method_exists($liste, 'items') ? $liste->items() : collect($liste)->all();

        return collect($lignes)->map(fn ($ligne) => $ligne->{$relation}?->prenom)->values()->all();
    }

    /**
     * Les noms complets de nos deux employés, dans l'ordre d'une liste d'employés.
     *
     * @return list<string>
     */
    private function nomsDesDeuxEmployes(mixed $employes): array
    {
        return collect($employes)
            ->filter(fn (Employe $employe) => in_array($employe->id, [$this->ali->id, $this->zahra->id], true))
            ->map(fn (Employe $employe) => $employe->nomComplet())
            ->values()
            ->all();
    }

    public function test_les_responsables_possibles_d_un_departement_se_listent_par_prenom(): void
    {
        Livewire::actingAs($this->creerCompteAdmin())
            ->test(DepartementIndex::class)
            ->call('nouveau')
            ->assertSeeInOrder(['Ali Zeid', 'Zahra Abdi']);
    }

    public function test_les_agents_d_un_departement_se_listent_par_prenom(): void
    {
        $departement = Departement::factory()->create();
        $this->zahra->update(['departement_id' => $departement->id]);
        $this->ali->update(['departement_id' => $departement->id]);

        $this->assertSame(['Ali', 'Zahra'], $departement->employesDirects->pluck('prenom')->all());
    }

    public function test_l_organigramme_classe_les_agents_d_une_unite_par_prenom(): void
    {
        $departement = Departement::factory()->create();
        $this->zahra->update(['departement_id' => $departement->id]);
        $this->ali->update(['departement_id' => $departement->id]);

        $unite = collect(app(OrganigrammeBuilder::class)->construire()->racines)
            ->first(fn ($noeud) => $noeud->departement->id === $departement->id);

        $this->assertSame(['Ali Zeid', 'Zahra Abdi'], $unite->employes->map(fn (Employe $employe) => $employe->nomComplet())->all());
    }

    public function test_la_recherche_d_un_employe_propose_les_resultats_par_prenom(): void
    {
        Livewire::actingAs($this->creerCompteRh())
            ->test(ContratIndex::class)
            ->call('nouveau')
            ->set('rechercheEmploye', 'Agent')
            ->assertSeeInOrder(['Ali Zeid', 'Zahra Abdi']);
    }

    public function test_le_filtre_par_employe_se_liste_par_prenom_dans_la_saisie_de_presence(): void
    {
        $composant = Livewire::actingAs($this->creerCompteRh())->test(Saisie::class);

        $this->assertSame(['Ali Zeid', 'Zahra Abdi'], $this->nomsDesDeuxEmployes($composant->viewData('employes')));
    }

    public function test_le_filtre_par_employe_se_liste_par_prenom_dans_les_justificatifs(): void
    {
        $composant = Livewire::actingAs($this->creerCompteRh())->test(Justificatifs::class);

        $this->assertSame(['Ali Zeid', 'Zahra Abdi'], $this->nomsDesDeuxEmployes($composant->viewData('employes')));
    }

    public function test_le_filtre_par_employe_se_liste_par_prenom_dans_les_conges(): void
    {
        $composant = Livewire::actingAs($this->creerCompteRh())->test(CongesPersonnel::class);

        $this->assertSame(['Ali Zeid', 'Zahra Abdi'], $this->nomsDesDeuxEmployes($composant->viewData('employes')));
    }

    public function test_la_colonne_employe_des_contrats_se_trie_par_prenom(): void
    {
        Contrat::factory()->for($this->zahra)->create();
        Contrat::factory()->for($this->ali)->create();

        $composant = Livewire::actingAs($this->creerCompteRh())->test(ContratIndex::class)->call('trierPar', 'employe');

        $this->assertSame(['Ali', 'Zahra'], $this->prenomsDeLaListe($composant->viewData('contrats')));
    }

    public function test_la_colonne_employe_des_conges_se_trie_par_prenom(): void
    {
        Conge::factory()->for($this->zahra)->create();
        Conge::factory()->for($this->ali)->create();

        $composant = Livewire::actingAs($this->creerCompteRh())->test(CongesPersonnel::class)->call('trierPar', 'employe');

        $this->assertSame(['Ali', 'Zahra'], $this->prenomsDeLaListe($composant->viewData('conges')));
    }

    public function test_la_colonne_employe_de_l_historique_de_paie_se_trie_par_prenom(): void
    {
        FichePaie::factory()->for($this->zahra)->create();
        FichePaie::factory()->for($this->ali)->create();

        $composant = Livewire::actingAs($this->creerCompteRh())->test(PaieHistorique::class)->call('trierPar', 'employe');

        $this->assertSame(['Ali', 'Zahra'], $this->prenomsDeLaListe($composant->viewData('fiches')));
    }

    public function test_la_colonne_employe_des_comptes_se_trie_par_prenom(): void
    {
        User::factory()->create(['employe_id' => $this->zahra->id]);
        User::factory()->create(['employe_id' => $this->ali->id]);

        $composant = Livewire::actingAs($this->creerCompteAdmin())->test(ComptesIndex::class)->call('trierPar', 'employe');

        $prenoms = array_values(array_filter($this->prenomsDeLaListe($composant->viewData('comptes'))));
        $this->assertSame(['Ali', 'Zahra'], $prenoms);
    }

    public function test_la_colonne_employe_des_justificatifs_se_trie_par_prenom(): void
    {
        JustificatifAbsence::factory()->for($this->zahra)->create();
        JustificatifAbsence::factory()->for($this->ali)->create();

        $composant = Livewire::actingAs($this->creerCompteRh())->test(Justificatifs::class)->call('trierPar', 'employe');

        $this->assertSame(['Ali', 'Zahra'], $this->prenomsDeLaListe($composant->viewData('justificatifs')));
    }

    public function test_la_colonne_employe_de_la_saisie_de_presence_se_trie_par_prenom(): void
    {
        Pointage::factory()->for($this->zahra)->manuel()->create(['date' => '2026-09-10']);
        Pointage::factory()->for($this->ali)->manuel()->create(['date' => '2026-09-11']);

        $composant = Livewire::actingAs($this->creerCompteRh())->test(Saisie::class)->call('trierPar', 'employe');

        $this->assertSame(['Ali', 'Zahra'], $this->prenomsDeLaListe($composant->viewData('pointages')));
    }

    public function test_la_colonne_responsable_des_departements_se_trie_par_prenom(): void
    {
        Departement::factory()->create(['nom' => 'Logistique', 'responsable_id' => $this->zahra->id]);
        Departement::factory()->create(['nom' => 'Comptabilité', 'responsable_id' => $this->ali->id]);

        $composant = Livewire::actingAs($this->creerCompteAdmin())->test(DepartementIndex::class)->call('trierPar', 'responsable');

        $this->assertSame(['Ali', 'Zahra'], $this->prenomsDeLaListe($composant->viewData('departements'), 'responsable'));
    }
}
