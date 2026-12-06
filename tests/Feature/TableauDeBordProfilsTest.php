<?php

namespace Tests\Feature;

use App\Enums\Droit;
use App\Enums\ProfilDroits;
use App\Enums\TypeConge;
use App\Livewire\TableauDeBord\Index;
use App\Models\Antenne;
use App\Models\Conge;
use App\Models\Contrat;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\EvenementEmploye;
use App\Models\FichePaie;
use App\Models\JustificatifAbsence;
use App\Models\Pointage;
use App\Models\User;
use App\Services\TableauDeBord\Indicateurs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Le tableau de bord de ceux qui tiennent le service : le DG, le service du personnel et la paie. Ce qu'il
 * y a à faire, avec un chiffre et un lien, selon les droits de chacun ; la file de travail est la même pour
 * tous les comptes d'un même profil.
 */
class TableauDeBordProfilsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Lundi 14 septembre 2026 ; weekend configuré : vendredi-samedi.
        $this->travelTo('2026-09-14 10:00:00');
    }

    public function test_le_dg_voit_ce_qui_attend_sa_signature_et_la_paie_a_valider(): void
    {
        $dg = $this->creerCompteDg();
        Conge::factory()->for(Employe::factory())->attestationASigner()->create();
        Conge::factory()->for(Employe::factory())->create();
        FichePaie::factory()->for(Employe::factory())->create(['annee' => 2026, 'mois' => 9]);
        FichePaie::factory()->for(Employe::factory())->validee()->create(['annee' => 2026, 'mois' => 9]);

        $comptes = $this->comptes($dg);

        $this->assertSame(1, $comptes['attestations_a_signer']);
        $this->assertSame(1, $comptes['attestations_a_etablir']);
        $this->assertSame(1, $comptes['fiches_a_valider']);
    }

    public function test_chaque_profil_ne_voit_que_les_taches_de_ses_droits(): void
    {
        Conge::factory()->for(Employe::factory())->attestationASigner()->create();
        JustificatifAbsence::factory()->for(Employe::factory())->create();
        FichePaie::factory()->for(Employe::factory())->create(['annee' => 2026, 'mois' => 9]);
        Employe::factory()->create(['matricule_pointeuse' => null]);

        // Le service du personnel prépare la paie mais ne la valide pas.
        $rh = array_keys($this->comptes($this->creerCompteRh()));
        $this->assertEqualsCanonicalizing(['attestations_a_signer', 'justificatifs', 'fiches_incompletes', 'sans_contrat'], $rh);

        // La paie ne voit que ce qui bloque ses fiches.
        $paie = array_keys($this->comptes($this->creerCompteAvecDroits(...ProfilDroits::Paie->droits())));
        $this->assertSame(['sans_contrat'], $paie);

        // Un compte sans droit de service n'a aucune tâche.
        $this->assertSame([], $this->comptes(User::factory()->create()));
    }

    public function test_les_contrats_qui_se_terminent_dans_les_trente_jours_sont_signales(): void
    {
        $bientot = Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Bientot']);
        Contrat::factory()->for($bientot)->cdd('2026-03-01', '2026-10-01')->create();

        // Hors fenêtre, déjà terminé, renouvelé, ou employé sorti : pas de signalement.
        Contrat::factory()->for(Employe::factory())->cdd('2026-03-01', '2026-12-31')->create();
        Contrat::factory()->for(Employe::factory())->cdd('2026-03-01', '2026-09-01')->create();
        $renouvele = Employe::factory()->create();
        Contrat::factory()->for($renouvele)->cdd('2026-03-01', '2026-09-30')->create();
        Contrat::factory()->for($renouvele)->create(['date_debut' => '2026-10-01']);
        Contrat::factory()->for(Employe::factory()->inactif())->cdd('2026-03-01', '2026-10-01')->create();

        $file = $this->file($this->creerCompteRh());

        $this->assertSame(1, $file['contrats']['nombre']);
        $this->assertStringContainsString('Awa Bientot', $file['contrats']['detail']);
        $this->assertStringContainsString('01/10/2026', $file['contrats']['detail']);

        // La paie, qui ne gère pas les contrats, n'a pas ce rappel.
        $this->assertArrayNotHasKey('contrats', $this->comptes($this->creerCompteAvecDroits(...ProfilDroits::Paie->droits())));
    }

    public function test_les_fiches_incompletes_et_les_employes_sans_contrat_sont_comptes_parmi_les_actifs(): void
    {
        $direction = Departement::factory()->create();
        $complet = ['matricule_pointeuse' => '1001', 'date_embauche' => '2026-01-05', 'departement_id' => $direction->id, 'antenne_id' => Antenne::factory()->create()->id];

        Contrat::factory()->for(Employe::factory()->create($complet))->create();
        Contrat::factory()->for(Employe::factory()->create([...$complet, 'matricule_pointeuse' => null]))->create();
        Contrat::factory()->for(Employe::factory()->create([...$complet, 'date_embauche' => null, 'matricule_pointeuse' => '1003']))->create();
        Employe::factory()->create([...$complet, 'matricule_pointeuse' => '1004']);
        // Un employé sorti n'est jamais signalé.
        Employe::factory()->inactif()->create(['matricule_pointeuse' => null, 'date_embauche' => null]);

        $file = $this->file($this->creerCompteRh());

        $this->assertSame(2, $file['fiches_incompletes']['nombre']);
        $this->assertStringContainsString('1 sans matricule pointeuse', $file['fiches_incompletes']['detail']);
        $this->assertStringContainsString("1 sans date d'embauche", $file['fiches_incompletes']['detail']);
        $this->assertSame(1, $file['sans_contrat']['nombre']);
    }

    public function test_un_employe_sans_antenne_est_signale_parmi_les_fiches_a_completer(): void
    {
        $direction = Departement::factory()->create();
        $antenne = Antenne::factory()->create();
        $complet = ['matricule_pointeuse' => '1001', 'date_embauche' => '2026-01-05', 'departement_id' => $direction->id, 'antenne_id' => $antenne->id];

        Employe::factory()->create($complet);
        $this->assertArrayNotHasKey('fiches_incompletes', $this->file($this->creerCompteRh()));

        Employe::factory()->create([...$complet, 'matricule_pointeuse' => '1002', 'antenne_id' => null]);
        Employe::factory()->create([...$complet, 'matricule_pointeuse' => '1003', 'antenne_id' => null]);
        // Un employé sorti n'est jamais signalé.
        Employe::factory()->inactif()->create([...$complet, 'matricule_pointeuse' => '1004', 'antenne_id' => null]);

        $file = $this->file($this->creerCompteRh());

        $this->assertSame(2, $file['fiches_incompletes']['nombre']);
        $this->assertSame('2 sans antenne', $file['fiches_incompletes']['detail']);
    }

    public function test_un_contrat_termine_ne_compte_pas_comme_contrat_actif(): void
    {
        Contrat::factory()->for(Employe::factory()->create(['matricule_pointeuse' => '1', 'departement_id' => Departement::factory()->create()->id]))
            ->cdd('2025-01-01', '2026-06-30')->create();

        $this->assertSame(1, $this->comptes($this->creerCompteRh())['sans_contrat']);
    }

    public function test_les_justificatifs_en_attente_sont_comptes_pour_ceux_qui_peuvent_decider(): void
    {
        JustificatifAbsence::factory()->for(Employe::factory())->create();
        JustificatifAbsence::factory()->for(Employe::factory())->accepte()->create();

        $this->assertSame(1, $this->comptes($this->creerCompteRh())['justificatifs']);
    }

    public function test_la_presence_porte_sur_la_semaine_du_dernier_jour_importe(): void
    {
        $employe = Employe::factory()->create(['date_embauche' => '2026-01-05']);
        // Dernier jour importé : jeudi 10 septembre ; fenêtre du 4 au 10 (weekend vendredi-samedi compris).
        foreach (['2026-09-06', '2026-09-07', '2026-09-09', '2026-09-10'] as $jour) {
            Pointage::factory()->for($employe)->create(['date' => $jour, 'heure_arrivee' => '08:00:00']);
        }
        Pointage::factory()->for($employe)->enRetard()->create(['date' => '2026-09-08']);

        $presence = app(Indicateurs::class)->presenceDeLaSemaine($this->creerCompteRh());

        $this->assertSame('2026-09-10', $presence['dernierJour']->toDateString());
        $this->assertSame('2026-09-04', $presence['debut']->toDateString());
        $this->assertSame(1, $presence['retards']);
        $this->assertSame(0, $presence['absences']);
        $this->assertSame(100.0, $presence['taux']);
    }

    public function test_sans_import_la_presence_invite_a_importer(): void
    {
        $presence = app(Indicateurs::class)->presenceDeLaSemaine($this->creerCompteRh());

        $this->assertNull($presence['dernierJour']);
        $this->assertNull($presence['taux']);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->assertSee('Aucun pointage importé');
    }

    public function test_la_carte_de_presence_donne_la_semaine_et_mene_au_rapport(): void
    {
        $employe = Employe::factory()->create(['date_embauche' => '2026-01-05']);
        Pointage::factory()->for($employe)->create(['date' => '2026-09-10']);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->assertSee('Présence · semaine du 04/09 au 10/09')
            ->assertSee(route('presence.rapport', ['du' => '2026-09-04', 'au' => '2026-09-10']));
    }

    public function test_l_effectif_et_les_unites_se_limitent_au_perimetre(): void
    {
        $manager = Employe::factory()->create();
        $departement = Departement::factory()->create(['responsable_id' => $manager->id]);
        Employe::factory()->count(2)->create(['departement_id' => $departement->id]);
        Employe::factory()->count(3)->create(['departement_id' => Departement::factory()->create()->id]);

        Livewire::actingAs(User::factory()->create(['employe_id' => $manager->id]))
            ->test(Index::class)
            ->assertViewHas('effectifActif', 2)
            ->assertViewHas('nombreUnites', 1);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->assertViewHas('effectifActif', 6);
    }

    public function test_les_employes_en_conge_aujourd_hui_sont_listes(): void
    {
        $enConge = Employe::factory()->create(['prenom' => 'Hodan', 'nom' => 'Reposee']);
        Conge::factory()->for($enConge)->acte()->create(['date_debut' => '2026-09-13', 'date_fin' => '2026-09-17', 'nombre_jours' => 5]);
        // Pas en congé aujourd'hui : demandé seulement, ou terminé.
        Conge::factory()->for(Employe::factory())->create(['date_debut' => '2026-09-14', 'date_fin' => '2026-09-14']);
        Conge::factory()->for(Employe::factory())->acte()->create(['date_debut' => '2026-09-01', 'date_fin' => '2026-09-10', 'nombre_jours' => 8]);

        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->assertSee('En congé aujourd')
            ->assertSee('Hodan Reposee');

        $this->assertCount(1, app(Indicateurs::class)->enCongeAujourdhui($this->creerCompteRh()));
        $this->assertCount(0, app(Indicateurs::class)->enCongeAujourdhui(User::factory()->create()));
    }

    public function test_les_variables_du_mois_ecoule_alimentent_la_paie(): void
    {
        $employe = Employe::factory()->create(['prenom' => 'Moussa', 'nom' => 'Variable', 'date_embauche' => '2026-01-05']);
        // La pointeuse a été importée les 2, 3, 5 et 12 août 2026 (colleague ponctuel).
        $this->enregistrerLesPointagesDuJour('2026-08-02', '2026-08-03', '2026-08-05', '2026-08-12');
        Pointage::factory()->for($employe)->enRetard()->create(['date' => '2026-08-05']);
        Conge::factory()->for($employe)->acte()->type(TypeConge::SansSolde)->create(['date_debut' => '2026-08-09', 'date_fin' => '2026-08-10', 'nombre_jours' => 2]);
        EvenementEmploye::factory()->for($employe)->miseAPied('2026-08-12', '2026-08-12')->create();

        $variables = app(Indicateurs::class)->variablesDuMois($this->creerCompteRh());

        $this->assertSame('Août 2026', $variables['mois']);
        $this->assertSame('2026-08-01', $variables['debut']->toDateString());
        $this->assertSame('2026-08-31', $variables['fin']->toDateString());
        // Absent les 2 et 3, en retard le 5, sans solde les 9 et 10, mis à pied le 12.
        $this->assertSame(2, $variables['absences']);
        $this->assertSame(0, $variables['absences_justifiees']);
        $this->assertSame(1, $variables['retards']);
        $this->assertSame(2, $variables['conges_sans_solde']);
        $this->assertSame(1, $variables['mises_a_pied']);
        $this->assertSame(1, $variables['employes_concernes']);
        $this->assertGreaterThan(0, $variables['jours_sans_donnees']);
    }

    public function test_le_panneau_des_variables_renvoie_au_rapport_du_mois_et_a_son_export(): void
    {
        $this->enregistrerLesPointagesDuJour('2026-08-02');

        $composant = Livewire::actingAs($this->creerCompteAvecDroits(...ProfilDroits::Paie->droits()))->test(Index::class);

        $composant
            ->assertSee('Variables de paie · Août 2026')
            ->assertSee(route('presence.rapport', ['du' => '2026-08-01', 'au' => '2026-08-31']))
            ->assertSee(route('presence.rapport.xlsx', ['du' => '2026-08-01', 'au' => '2026-08-31']))
            ->assertSee('sans pointage importé');

        // Réservé à ceux qui préparent la paie et consultent la présence.
        Livewire::actingAs(User::factory()->create())->test(Index::class)->assertDontSee('Variables de paie');
    }

    public function test_le_panneau_de_la_file_de_travail_est_partage_et_vide_quand_tout_est_traite(): void
    {
        Livewire::actingAs($this->creerCompteRh())
            ->test(Index::class)
            ->assertSee('À traiter')
            ->assertSee('Rien à traiter');

        Conge::factory()->for(Employe::factory())->attestationASigner()->create();

        Livewire::actingAs($this->creerCompteDg())
            ->test(Index::class)
            ->assertSee('Attestations de congé à faire signer')
            ->assertDontSee('Rien à traiter');

        Livewire::actingAs(User::factory()->create())->test(Index::class)->assertDontSee('À traiter');
    }

    public function test_les_listes_de_conges_sont_reservees_a_ceux_qui_etablissent_les_attestations(): void
    {
        Conge::factory()->for(Employe::factory())->attestationASigner()->create();

        Livewire::actingAs($this->creerCompteRh())->test(Index::class)->assertSee('Demandes de congé en cours')->assertSee('Derniers congés actés');
        Livewire::actingAs($this->creerCompteAvecDroits(...ProfilDroits::Paie->droits()))->test(Index::class)
            ->assertDontSee('Demandes de congé en cours')
            ->assertDontSee('Derniers congés actés');
    }

    public function test_le_profil_paie_ne_saisit_ni_la_presence_ni_les_conges(): void
    {
        // Une unité existe : un compte à périmètre global n'en devient pas « manager » pour autant.
        Departement::factory()->create();
        $paie = $this->creerCompteAvecDroits(...ProfilDroits::Paie->droits());

        $this->assertTrue($paie->peutConsulterPresence());
        $this->assertFalse($paie->peutSaisirPresence());
        $this->assertFalse($paie->peutSaisirCongePourAutrui());
        $this->assertFalse($this->creerCompteAvecDroits(Droit::PersonnelConsulter)->peutConsulterPresence());
    }

    public function test_le_profil_paie_peut_consulter_la_presence(): void
    {
        $this->assertContains(Droit::PresenceConsulter, ProfilDroits::Paie->droits());
        $this->assertTrue($this->creerCompteAvecDroits(...ProfilDroits::Paie->droits())->peutConsulterPresence());
    }

    public function test_la_paie_du_mois_est_visible_de_ceux_qui_preparent_la_paie(): void
    {
        FichePaie::factory()->for(Employe::factory())->create(['annee' => 2026, 'mois' => 9]);

        Livewire::actingAs($this->creerCompteRh())->test(Index::class)->assertSee('Masse salariale · Septembre 2026');
        Livewire::actingAs($this->creerCompteAvecDroits(...ProfilDroits::Paie->droits()))->test(Index::class)->assertSee('Masse salariale · Septembre 2026');
        Livewire::actingAs(User::factory()->create())->test(Index::class)->assertDontSee('Masse salariale');
    }

    /**
     * Nombre de tâches par clé pour ce compte.
     *
     * @return array<string, int>
     */
    private function comptes(User $utilisateur): array
    {
        return array_map(fn (array $tache) => $tache['nombre'], $this->file($utilisateur));
    }

    /**
     * File de travail du compte, indexée par clé de tâche.
     *
     * @return array<string, array{cle: string, libelle: string, nombre: int, detail: ?string, route: string}>
     */
    private function file(User $utilisateur): array
    {
        return collect(app(Indicateurs::class)->fileDeTravail($utilisateur))->keyBy('cle')->all();
    }
}
