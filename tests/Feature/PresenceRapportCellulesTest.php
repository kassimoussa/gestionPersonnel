<?php

namespace Tests\Feature;

use App\Livewire\Presence\Justificatifs;
use App\Livewire\Presence\Rapport;
use App\Livewire\Presence\Saisie;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\JustificatifAbsence;
use App\Models\PassagePointeuse;
use App\Models\Pointage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Cliquer une cellule du rapport de présence : le détail du jour, puis la correction du pointage
 * ou la justification de l'absence, avec le formulaire déjà rempli.
 */
class PresenceRapportCellulesTest extends TestCase
{
    use RefreshDatabase;

    private User $compteManager;

    private Employe $employe;

    private Employe $autreEmploye;

    protected function setUp(): void
    {
        parent::setUp();

        // Mercredi 16 septembre 2026 ; weekend configuré : vendredi-samedi.
        $this->travelTo('2026-09-16 12:00:00');

        $manager = Employe::factory()->create();
        $departement = Departement::factory()->create(['nom' => 'Comptabilité', 'responsable_id' => $manager->id]);
        $this->employe = Employe::factory()->create([
            'prenom' => 'Moussa', 'nom' => 'Demandeur', 'departement_id' => $departement->id, 'date_embauche' => '2026-01-05',
        ]);
        $this->autreEmploye = Employe::factory()->create([
            'prenom' => 'Hodan', 'nom' => 'Ailleurs', 'departement_id' => Departement::factory()->create()->id,
        ]);
        $this->compteManager = User::factory()->create(['employe_id' => $manager->id]);

        // La pointeuse a été importée les 13 et 14 septembre.
        $this->enregistrerLesPointagesDuJour('2026-09-13', '2026-09-14');
    }

    public function test_un_clic_sur_une_absence_ouvre_le_detail_avec_la_correction_et_la_justification(): void
    {
        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirCellule', $this->employe->id, '2026-09-14')
            ->assertSet('celluleEmployeId', $this->employe->id)
            ->assertSee('Moussa Demandeur')
            ->assertSee('Lundi 14 septembre 2026')
            ->assertSee('Absence non justifiée')
            ->assertSee('Corriger le pointage')
            ->assertSee(route('presence.saisie', ['employe' => $this->employe->id, 'date' => '2026-09-14']))
            ->assertSee('Enregistrer une justification')
            ->assertSee(route('presence.justificatifs', ['employe' => $this->employe->id, 'date' => '2026-09-14']));
    }

    /**
     * Les textes apparaissent dans la page, chacun après le précédent (assertSeeInOrder de Livewire ne retrouve pas
     * les libellés accentués).
     *
     * @param  list<string>  $textes
     */
    private function assertDansLOrdre(string $html, array $textes): void
    {
        $position = 0;

        foreach ($textes as $texte) {
            $trouve = mb_strpos($html, $texte, $position);
            $this->assertNotFalse($trouve, "« {$texte} » absent, ou avant le texte précédent.");
            $position = $trouve + mb_strlen($texte);
        }
    }

    /**
     * @param  list<string>  $heures
     */
    private function passer(array $heures, string $date = '2026-09-13'): void
    {
        foreach ($heures as $heure) {
            PassagePointeuse::factory()->for($this->employe)->create(['moment' => "{$date} {$heure}"]);
        }
    }

    public function test_le_detail_donne_les_quatre_badgeages_de_la_journee_avec_leur_libelle(): void
    {
        $this->passer(['07:58:00', '12:02:00', '13:05:00', '17:31:00']);

        $composant = Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirCellule', $this->employe->id, '2026-09-13');

        $this->assertDansLOrdre($composant->html(), ['Badgeages de la pointeuse', '07:58', 'Arrivée', '12:02', 'Départ en pause', '13:05', 'Retour de pause', '17:31', 'Départ']);
    }

    public function test_sans_quatre_badgeages_le_detail_donne_les_heures_sans_libelle(): void
    {
        $this->passer(['07:58:00', '12:02:00', '17:31:00']);

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirCellule', $this->employe->id, '2026-09-13')
            ->assertSeeInOrder(['Badgeages de la pointeuse', '07:58', '12:02', '17:31'])
            ->assertDontSee('Départ en pause')
            ->assertDontSee('Retour de pause');
    }

    public function test_un_double_badgeage_ne_compte_qu_une_fois_et_garde_les_libelles(): void
    {
        // 07:58:10 et 07:58:40 : le même badgeage, pris deux fois. Il reste bien quatre moments distincts.
        $this->passer(['07:58:10', '07:58:40', '12:02:00', '13:05:00', '17:31:00']);

        $html = Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirCellule', $this->employe->id, '2026-09-13')
            ->html();

        $this->assertDansLOrdre($html, ['Badgeages de la pointeuse', '07:58', 'Arrivée', '12:02', 'Départ en pause', '13:05', 'Retour de pause', '17:31', 'Départ']);
        $this->assertSame(1, substr_count($html, '07:58'));
    }

    public function test_le_detail_ne_montre_que_les_badgeages_du_jour_et_de_l_employe_choisis(): void
    {
        $this->passer(['07:58:00'], '2026-09-13');
        $this->passer(['06:41:00'], '2026-09-14');
        PassagePointeuse::factory()->for($this->autreEmploye)->create(['moment' => '2026-09-13 06:12:00']);

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirCellule', $this->employe->id, '2026-09-13')
            ->assertSee('07:58')
            ->assertDontSee('06:41')
            ->assertDontSee('06:12');
    }

    public function test_sans_badgeage_enregistre_le_detail_n_affiche_pas_la_liste(): void
    {
        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirCellule', $this->employe->id, '2026-09-13')
            ->assertDontSee('Badgeages de la pointeuse');
    }

    public function test_le_detail_d_un_jour_present_donne_les_heures_et_n_offre_pas_de_justification(): void
    {
        Pointage::factory()->for($this->employe)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:05:00', 'heure_depart' => '17:10:00']);

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirCellule', $this->employe->id, '2026-09-13')
            ->assertSee('Présent')
            ->assertSee('08:05')
            ->assertSee('17:10')
            ->assertSee('Corriger le pointage')
            ->assertDontSee('Enregistrer une justification');
    }

    public function test_le_detail_d_une_absence_justifiee_rappelle_le_motif(): void
    {
        JustificatifAbsence::factory()->for($this->employe)->accepte()->create(['date' => '2026-09-14', 'motif' => 'Rendez-vous médical']);

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirCellule', $this->employe->id, '2026-09-14')
            ->assertSee('Absence justifiée')
            ->assertSee('Rendez-vous médical')
            ->assertDontSee('Enregistrer une justification');
    }

    public function test_sans_le_droit_de_saisir_le_detail_s_affiche_sans_les_actions(): void
    {
        // La règle d'accès à la saisie décide : le détail reste consultable, sans correction ni justification.
        Gate::before(fn ($utilisateur, string $capacite) => $capacite === 'saisir' ? false : null);

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirCellule', $this->employe->id, '2026-09-14')
            ->assertSee('Moussa Demandeur')
            ->assertSee('Absence non justifiée')
            ->assertDontSee('Corriger le pointage')
            ->assertDontSee('Enregistrer une justification');
    }

    public function test_le_detail_ne_s_ouvre_ni_hors_du_perimetre_ni_pour_une_date_invalide(): void
    {
        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirCellule', $this->autreEmploye->id, '2026-09-14')
            ->assertSet('celluleEmployeId', null)
            ->call('ouvrirCellule', $this->employe->id, 'pas-une-date')
            ->assertSet('celluleEmployeId', null)
            ->call('ouvrirCellule', $this->employe->id, '2026-09-14')
            ->assertSet('celluleEmployeId', $this->employe->id)
            ->call('fermerCellule')
            ->assertSet('celluleEmployeId', null)
            ->assertSet('celluleDate', null);
    }

    public function test_la_saisie_s_ouvre_sur_l_employe_et_le_jour_du_rapport(): void
    {
        Livewire::withQueryParams(['employe' => $this->employe->id, 'date' => '2026-09-14'])
            ->actingAs($this->creerCompteRh())
            ->test(Saisie::class)
            ->assertSet('formulaireOuvert', true)
            ->assertSet('employe_id', $this->employe->id)
            ->assertSet('date', '2026-09-14')
            ->assertSet('editId', null);
    }

    public function test_la_saisie_reprend_le_pointage_existant_du_jour(): void
    {
        $pointage = Pointage::factory()->for($this->employe)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:30:00', 'heure_depart' => '16:45:00']);

        Livewire::withQueryParams(['employe' => $this->employe->id, 'date' => '2026-09-13'])
            ->actingAs($this->creerCompteRh())
            ->test(Saisie::class)
            ->assertSet('formulaireOuvert', true)
            ->assertSet('editId', $pointage->id)
            ->assertSet('heure_arrivee', '08:30')
            ->assertSet('heure_depart', '16:45');
    }

    public function test_la_saisie_ignore_un_employe_hors_de_son_perimetre(): void
    {
        Livewire::withQueryParams(['employe' => $this->autreEmploye->id, 'date' => '2026-09-14'])
            ->actingAs($this->compteManager)
            ->test(Saisie::class)
            ->assertSet('formulaireOuvert', false)
            ->assertSet('employe_id', null);
    }

    public function test_les_justificatifs_s_ouvrent_sur_l_employe_et_le_jour_du_rapport(): void
    {
        Livewire::withQueryParams(['employe' => $this->employe->id, 'date' => '2026-09-14'])
            ->actingAs($this->creerCompteRh())
            ->test(Justificatifs::class)
            ->assertSet('formulaireOuvert', true)
            ->assertSet('employe_id', $this->employe->id)
            ->assertSet('date', '2026-09-14');

        Livewire::withQueryParams(['employe' => $this->autreEmploye->id, 'date' => '2026-09-14'])
            ->actingAs($this->compteManager)
            ->test(Justificatifs::class)
            ->assertSet('formulaireOuvert', false);
    }
}
