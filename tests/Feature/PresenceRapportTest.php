<?php

namespace Tests\Feature;

use App\Enums\StatutPresence;
use App\Livewire\Presence\Rapport;
use App\Models\Antenne;
use App\Models\Conge;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\EvenementEmploye;
use App\Models\JustificatifAbsence;
use App\Models\Pointage;
use App\Models\User;
use App\Services\Pointages\RapportPresence;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PresenceRapportTest extends TestCase
{
    use RefreshDatabase;

    private User $compteManager;

    private Departement $departement;

    private Employe $employe;

    private Employe $autreEmploye;

    protected function setUp(): void
    {
        parent::setUp();

        // Mercredi 16 septembre 2026 ; weekend configuré : vendredi-samedi.
        $this->travelTo('2026-09-16 12:00:00');

        $manager = Employe::factory()->create();
        $this->departement = Departement::factory()->create(['nom' => 'Comptabilité', 'responsable_id' => $manager->id]);
        $this->employe = Employe::factory()->create([
            'prenom' => 'Moussa', 'nom' => 'Demandeur', 'departement_id' => $this->departement->id, 'date_embauche' => '2026-01-05',
        ]);
        $this->autreEmploye = Employe::factory()->create([
            'prenom' => 'Hodan', 'nom' => 'Ailleurs', 'departement_id' => Departement::factory()->create(['nom' => 'Logistique'])->id,
        ]);
        $this->compteManager = User::factory()->create(['employe_id' => $manager->id]);
    }

    public function test_le_statut_de_chaque_jour_croise_pointages_conges_et_calendrier(): void
    {
        // Dimanche : arrivée dans la tolérance (08:00 + 15 min)
        Pointage::factory()->for($this->employe)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:15:00']);
        // Lundi : arrivée à 08:30, en retard
        Pointage::factory()->for($this->employe)->enRetard()->create(['date' => '2026-09-14']);
        // Mardi : congé approuvé
        Conge::factory()->for($this->employe)->acte()->create(['date_debut' => '2026-09-15', 'date_fin' => '2026-09-15', 'nombre_jours' => 1]);

        $rapport = app(RapportPresence::class)->generer(
            collect([$this->employe]),
            CarbonImmutable::parse('2026-09-13'),
            CarbonImmutable::parse('2026-09-19'),
        );

        $jours = $rapport[0]['jours'];
        $this->assertSame(StatutPresence::Present, $jours['2026-09-13']['statut']);
        $this->assertSame(StatutPresence::Retard, $jours['2026-09-14']['statut']);
        $this->assertSame(StatutPresence::Conge, $jours['2026-09-15']['statut']);
        $this->assertSame(StatutPresence::EnCours, $jours['2026-09-16']['statut']);
        $this->assertSame(StatutPresence::NonApplicable, $jours['2026-09-17']['statut']);
        $this->assertSame(StatutPresence::Weekend, $jours['2026-09-18']['statut']);
        $this->assertSame(StatutPresence::Weekend, $jours['2026-09-19']['statut']);
        $this->assertSame(
            ['present' => 1, 'retard' => 1, 'conge' => 1, 'mise_a_pied' => 0, 'absence' => 0, 'absence_justifiee' => 0],
            $rapport[0]['totaux'],
        );
    }

    public function test_le_jour_courant_sans_pointage_est_en_cours_et_les_jours_passes_restent_des_absences(): void
    {
        $this->enregistrerLesPointagesDuJour('2026-09-14', '2026-09-15');
        $rapport = app(RapportPresence::class);
        $periode = [CarbonImmutable::parse('2026-09-14'), CarbonImmutable::parse('2026-09-16')];

        $jours = $rapport->generer(collect([$this->employe]), ...$periode)[0]['jours'];
        $this->assertSame(StatutPresence::Absence, $jours['2026-09-14']['statut']);
        $this->assertSame(StatutPresence::Absence, $jours['2026-09-15']['statut']);
        $this->assertSame(StatutPresence::EnCours, $jours['2026-09-16']['statut']);

        $totaux = $rapport->generer(collect([$this->employe]), ...$periode)[0]['totaux'];
        $this->assertSame(2, $totaux['absence']);
        $this->assertArrayNotHasKey('en_cours', $totaux);

        // Un pointage enregistré plus tard dans la journée donne le statut habituel.
        $pointage = Pointage::factory()->for($this->employe)->create(['date' => '2026-09-16', 'heure_arrivee' => '10:30:00', 'heure_depart' => null]);
        $this->assertSame(StatutPresence::Retard, $rapport->generer(collect([$this->employe]), ...$periode)[0]['jours']['2026-09-16']['statut']);

        $pointage->update(['heure_arrivee' => '08:10:00']);
        $this->assertSame(StatutPresence::Present, $rapport->generer(collect([$this->employe]), ...$periode)[0]['jours']['2026-09-16']['statut']);
    }

    public function test_le_jour_courant_reste_weekend_ou_conge_quand_c_est_le_cas(): void
    {
        $rapport = app(RapportPresence::class);

        Conge::factory()->for($this->employe)->acte()->create(['date_debut' => '2026-09-16', 'date_fin' => '2026-09-16', 'nombre_jours' => 1]);
        $jour = CarbonImmutable::parse('2026-09-16');
        $this->assertSame(StatutPresence::Conge, $rapport->generer(collect([$this->employe]), $jour, $jour)[0]['jours']['2026-09-16']['statut']);

        // Vendredi 18 septembre 2026 : jour de weekend configuré.
        $this->travelTo('2026-09-18 12:00:00');
        $jour = CarbonImmutable::parse('2026-09-18');
        $this->assertSame(StatutPresence::Weekend, $rapport->generer(collect([$this->employe]), $jour, $jour)[0]['jours']['2026-09-18']['statut']);
    }

    public function test_la_legende_du_rapport_affiche_le_statut_en_cours(): void
    {
        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->assertSee('En cours (jour courant, pas encore de pointage)');
    }

    public function test_un_jour_avant_l_embauche_n_est_pas_une_absence(): void
    {
        $this->enregistrerLesPointagesDuJour('2026-01-05');

        $rapport = app(RapportPresence::class)->generer(
            collect([$this->employe]),
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-01-05'),
        );

        $jours = $rapport[0]['jours'];
        // Le 1er janvier est férié : comme le weekend, il prime sur « hors période ».
        $this->assertSame(StatutPresence::Ferie, $jours['2026-01-01']['statut']);
        $this->assertSame(StatutPresence::Weekend, $jours['2026-01-02']['statut']);
        $this->assertSame(StatutPresence::NonApplicable, $jours['2026-01-04']['statut']);
        $this->assertSame(StatutPresence::Absence, $jours['2026-01-05']['statut']);
    }

    public function test_un_jour_sans_aucun_pointage_dans_l_entreprise_n_est_pas_une_absence(): void
    {
        // Un collègue a pointé le dimanche 13 : l'absence de l'employé ce jour-là est réelle.
        $this->enregistrerLesPointagesDuJour('2026-09-13');

        $lignes = app(RapportPresence::class)->generer(
            collect([$this->employe]),
            CarbonImmutable::parse('2026-09-13'),
            CarbonImmutable::parse('2026-09-16'),
        );

        $jours = $lignes[0]['jours'];
        $this->assertSame(StatutPresence::Absence, $jours['2026-09-13']['statut']);
        // Personne n'a pointé les 14 et 15 : les pointages n'ont sans doute pas été importés.
        $this->assertSame(StatutPresence::AucuneDonnee, $jours['2026-09-14']['statut']);
        $this->assertSame(StatutPresence::AucuneDonnee, $jours['2026-09-15']['statut']);
        $this->assertSame(StatutPresence::EnCours, $jours['2026-09-16']['statut']);
        $this->assertSame(1, $lignes[0]['totaux']['absence']);
        $this->assertArrayNotHasKey('aucune_donnee', $lignes[0]['totaux']);
    }

    public function test_un_pointage_saisi_a_la_main_ne_prouve_pas_que_les_pointages_du_jour_sont_importes(): void
    {
        $collegue = Employe::factory()->create();
        $this->enregistrerLesPointagesDuJour('2026-09-13');
        // Une correction manuelle les 14 et 15 : la pointeuse n'a pas été importée ces jours-là.
        Pointage::factory()->manuel()->for($collegue)->create(['date' => '2026-09-14', 'heure_arrivee' => '08:00:00']);
        Pointage::factory()->manuel()->for($this->employe)->create(['date' => '2026-09-15', 'heure_arrivee' => '08:00:00']);

        $jours = app(RapportPresence::class)->generer(
            collect([$this->employe]),
            CarbonImmutable::parse('2026-09-13'),
            CarbonImmutable::parse('2026-09-15'),
        )[0]['jours'];

        $this->assertSame(StatutPresence::Absence, $jours['2026-09-13']['statut']);
        $this->assertSame(StatutPresence::AucuneDonnee, $jours['2026-09-14']['statut']);
        // Le pointage manuel de l'employé lui-même reste un pointage réel.
        $this->assertSame(StatutPresence::Present, $jours['2026-09-15']['statut']);
    }

    public function test_sans_aucun_import_les_pointages_manuels_ne_font_pas_des_jours_avec_donnees(): void
    {
        Pointage::factory()->manuel()->for(Employe::factory()->create())->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);

        $jours = app(RapportPresence::class)->joursSansDonnees(CarbonImmutable::parse('2026-09-13'), CarbonImmutable::parse('2026-09-15'));

        $this->assertSame(['2026-09-13', '2026-09-14', '2026-09-15'], array_map(fn (CarbonImmutable $jour) => $jour->toDateString(), $jours));
    }

    public function test_une_justification_acceptee_et_un_conge_priment_sur_l_absence_de_donnees(): void
    {
        JustificatifAbsence::factory()->for($this->employe)->accepte()->create(['date' => '2026-09-14']);
        Conge::factory()->for($this->employe)->acte()->create(['date_debut' => '2026-09-15', 'date_fin' => '2026-09-15', 'nombre_jours' => 1]);

        $jours = app(RapportPresence::class)->generer(
            collect([$this->employe]),
            CarbonImmutable::parse('2026-09-14'),
            CarbonImmutable::parse('2026-09-15'),
        )[0]['jours'];

        $this->assertSame(StatutPresence::AbsenceJustifiee, $jours['2026-09-14']['statut']);
        $this->assertSame(StatutPresence::Conge, $jours['2026-09-15']['statut']);
    }

    public function test_les_jours_sans_donnees_sont_les_jours_ouvres_passes_sans_aucun_pointage(): void
    {
        $this->enregistrerLesPointagesDuJour('2026-09-14');

        $jours = app(RapportPresence::class)->joursSansDonnees(
            CarbonImmutable::parse('2026-09-13'),
            CarbonImmutable::parse('2026-09-20'),
        );

        // Le 16 est le jour courant, le 17 est à venir, les 18 et 19 sont en weekend, le 20 est à venir.
        $this->assertSame(['2026-09-13', '2026-09-15'], array_map(fn (CarbonImmutable $jour) => $jour->toDateString(), $jours));
    }

    public function test_les_employes_du_rapport_sont_classes_par_prenom_puis_par_nom(): void
    {
        foreach ([['Zahra', 'Abdi'], ['Ali', 'Zeid'], ['Ali', 'Abdi']] as [$prenom, $nom]) {
            Employe::factory()->create(['prenom' => $prenom, 'nom' => $nom, 'departement_id' => $this->departement->id, 'date_embauche' => '2026-01-05']);
        }

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->assertSeeInOrder(['Ali Abdi', 'Ali Zeid', 'Moussa Demandeur', 'Zahra Abdi']);
    }

    public function test_le_rapport_signale_les_jours_sans_pointage_et_ne_les_compte_pas_en_absence(): void
    {
        $this->enregistrerLesPointagesDuJour('2026-09-13');

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->set('date_debut', '2026-09-13')
            ->set('date_fin', '2026-09-16')
            ->assertSee('ne sont pas comptés en absence')
            ->assertSee('Fermer cette alerte')
            ->assertSee('14/09/2026')
            ->assertSee('15/09/2026')
            ->assertSee('Aucune donnée (aucun pointage importé ce jour-là)')
            ->set('date_fin', '2026-09-13')
            ->assertDontSee('ne sont pas comptés en absence')
            ->assertDontSee('Fermer cette alerte');
    }

    public function test_la_synthese_donne_le_taux_de_presence_et_les_totaux_de_la_periode(): void
    {
        $this->enregistrerLesPointagesDuJour('2026-09-15');
        Pointage::factory()->for($this->employe)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);
        Pointage::factory()->for($this->employe)->enRetard()->create(['date' => '2026-09-14']);
        EvenementEmploye::factory()->for($this->employe)->miseAPied('2026-09-16', '2026-09-16')->create();

        $rapport = app(RapportPresence::class);
        $lignes = $rapport->generer(collect([$this->employe]), CarbonImmutable::parse('2026-09-13'), CarbonImmutable::parse('2026-09-16'));

        // Présent le 13, en retard le 14, absent le 15 : 2 jours de présence sur 3 jours attendus.
        $this->assertSame([
            'employes' => 1,
            'jours_presence' => 2,
            'jours_attendus' => 3,
            'retards' => 1,
            'absences' => 1,
            'absences_justifiees' => 0,
            'conges' => 0,
            'mises_a_pied' => 1,
            'taux_presence' => 66.7,
        ], $rapport->synthese($lignes));
    }

    public function test_sans_jour_attendu_le_taux_de_presence_est_inconnu(): void
    {
        $lignes = app(RapportPresence::class)->generer(collect([$this->employe]), CarbonImmutable::parse('2026-09-18'), CarbonImmutable::parse('2026-09-19'));

        $this->assertNull(app(RapportPresence::class)->synthese($lignes)['taux_presence']);
    }

    public function test_la_page_affiche_la_synthese_et_les_colonnes_de_totaux(): void
    {
        $this->enregistrerLesPointagesDuJour('2026-09-15');
        Pointage::factory()->for($this->employe)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);
        Pointage::factory()->for($this->employe)->enRetard()->create(['date' => '2026-09-14']);

        $composant = Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->set('date_debut', '2026-09-13')
            ->set('date_fin', '2026-09-15')
            ->assertSee('Taux de présence')
            ->assertSee('67 %')
            ->assertSee('2 jours de présence sur 3 attendus')
            ->assertSee('Cong.')
            ->assertDontSee('M.à.p.');

        // La colonne des mises à pied n'apparaît que lorsqu'il y en a dans la période.
        EvenementEmploye::factory()->for($this->employe)->miseAPied('2026-09-15', '2026-09-15')->create();
        $composant->call('$refresh')->assertSee('M.à.p.');
    }

    public function test_les_raccourcis_de_periode_remplissent_les_dates(): void
    {
        $composant = Livewire::actingAs($this->compteManager)->test(Rapport::class);

        $composant->call('raccourci', 'mois_precedent')->assertSet('date_debut', '2026-08-01')->assertSet('date_fin', '2026-08-31');
        $composant->call('raccourci', 'ce_mois')->assertSet('date_debut', '2026-09-01')->assertSet('date_fin', '2026-09-16');
        $composant->call('raccourci', 'sept_jours')->assertSet('date_debut', '2026-09-10')->assertSet('date_fin', '2026-09-16');
        $composant->call('raccourci', 'aujourdhui')->assertSet('date_debut', '2026-09-16')->assertSet('date_fin', '2026-09-16');

        // Un raccourci inconnu ne change rien.
        $composant->call('raccourci', 'n_importe_quoi')->assertSet('date_debut', '2026-09-16')->assertSet('date_fin', '2026-09-16');
    }

    public function test_la_recherche_filtre_les_employes_par_nom_prenom_ou_matricule(): void
    {
        Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Comptable', 'matricule' => 'M-777', 'departement_id' => $this->departement->id]);

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->assertSee('Moussa Demandeur')
            ->assertSee('Awa Comptable')
            ->set('recherche', 'awa')
            ->assertSee('Awa Comptable')
            ->assertDontSee('Moussa Demandeur')
            ->set('recherche', 'M-777')
            ->assertSee('Awa Comptable')
            ->assertDontSee('Moussa Demandeur')
            ->set('recherche', 'introuvable')
            ->assertDontSee('Awa Comptable')
            ->assertDontSee('Moussa Demandeur');
    }

    public function test_le_filtre_des_anomalies_ne_garde_que_les_retards_et_absences_sans_fausser_la_synthese(): void
    {
        $parfait = Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Ponctuelle', 'departement_id' => $this->departement->id, 'date_embauche' => '2026-01-05']);

        foreach (['2026-09-13', '2026-09-14', '2026-09-15'] as $jour) {
            Pointage::factory()->for($parfait)->create(['date' => $jour, 'heure_arrivee' => '08:00:00']);
        }
        Pointage::factory()->for($this->employe)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);
        Pointage::factory()->for($this->employe)->create(['date' => '2026-09-14', 'heure_arrivee' => '08:00:00']);
        // Moussa est absent le 15 : un collègue a pointé ce jour-là.

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->set('date_debut', '2026-09-13')
            ->set('date_fin', '2026-09-15')
            ->assertSee('Awa Ponctuelle')
            ->assertSee('Moussa Demandeur')
            ->set('filtre', 'anomalies')
            ->assertSee('Moussa Demandeur')
            ->assertDontSee('Awa Ponctuelle')
            // Le taux reste celui de tout le périmètre : 5 jours de présence sur 6 attendus.
            ->assertSee('83 %');
    }

    public function test_les_filtres_se_lisent_dans_l_adresse_de_la_page(): void
    {
        Livewire::withQueryParams([
            'du' => '2026-09-01',
            'au' => '2026-09-10',
            'departement' => $this->departement->id,
            'q' => 'Moussa',
            'filtre' => 'anomalies',
        ])
            ->actingAs($this->compteManager)
            ->test(Rapport::class)
            ->assertSet('date_debut', '2026-09-01')
            ->assertSet('date_fin', '2026-09-10')
            ->assertSet('departement_id', $this->departement->id)
            ->assertSet('recherche', 'Moussa')
            ->assertSet('filtre', 'anomalies');
    }

    public function test_un_filtre_inconnu_dans_l_adresse_affiche_tout_le_monde(): void
    {
        Livewire::withQueryParams(['filtre' => 'n_importe_quoi'])
            ->actingAs($this->compteManager)
            ->test(Rapport::class)
            ->assertSee('Moussa Demandeur');
    }

    public function test_le_rapport_est_pagine_et_la_synthese_porte_sur_tout_le_perimetre(): void
    {
        foreach (range(1, 30) as $numero) {
            Employe::factory()->create([
                'prenom' => 'Nadia', 'nom' => sprintf('Dupont%02d', $numero),
                'departement_id' => $this->departement->id, 'date_embauche' => '2026-01-05',
            ]);
        }

        // 31 employés dans le département, dont Moussa Demandeur qui vient en premier par ordre alphabétique des prénoms.
        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->assertSee('Moussa Demandeur')
            ->assertSee('Dupont24')
            ->assertDontSee('Dupont25')
            ->assertSee('1 à 25 sur 31')
            ->assertSee('31 employés')
            ->assertSee('Page 1 sur 2')
            ->call('gotoPage', 2)
            ->assertSee('Dupont25')
            ->assertSee('Dupont30')
            ->assertDontSee('Moussa Demandeur')
            ->assertSee('26 à 31 sur 31')
            ->assertSee('Page 2 sur 2')
            // Un filtre ramène à la première page.
            ->set('recherche', 'Dupont0')
            ->assertSee('Dupont01')
            ->assertSee('1 à 9 sur 9');
    }

    public function test_le_manager_est_limite_a_son_departement(): void
    {
        $this->actingAs($this->compteManager)->get('/presence/rapport')->assertOk()->assertSeeLivewire(Rapport::class);

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->assertSet('departement_id', $this->departement->id)
            ->assertSee('Moussa Demandeur')
            ->assertSee('Comptabilité')
            ->assertDontSee('Hodan Ailleurs')
            ->assertDontSee('Logistique')
            ->set('departement_id', $this->autreEmploye->departement_id)
            ->assertSet('departement_id', null)
            ->assertDontSee('Hodan Ailleurs');
    }

    public function test_la_dg_voit_tout_le_monde_et_filtre_par_departement(): void
    {
        $composant = Livewire::actingAs($this->compteDg())
            ->test(Rapport::class)
            ->assertSet('departement_id', null)
            ->assertSee('Moussa Demandeur')
            ->assertSee('Hodan Ailleurs');

        $composant->set('departement_id', $this->departement->id)
            ->assertSee('Moussa Demandeur')
            ->assertDontSee('Hodan Ailleurs');
    }

    public function test_le_rapport_se_restreint_a_une_antenne_et_la_synthese_suit(): void
    {
        $dikhil = Antenne::factory()->create(['nom' => 'Antenne de Dikhil']);
        $this->employe->update(['antenne_id' => $dikhil->id]);
        Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Siege', 'departement_id' => $this->departement->id, 'date_embauche' => '2026-01-05']);
        $debut = CarbonImmutable::parse('2026-09-13');
        $fin = CarbonImmutable::parse('2026-09-16');

        $tous = app(RapportPresence::class)->consulter($this->compteManager, $debut, $fin);
        $dikhilSeule = app(RapportPresence::class)->consulter($this->compteManager, $debut, $fin, antenneId: $dikhil->id);

        $this->assertSame(2, $tous['synthese']['employes']);
        $this->assertSame(['Moussa Demandeur'], array_map(fn (array $ligne) => $ligne['employe']->nomComplet(), $dikhilSeule['lignes']));
        $this->assertSame(1, $dikhilSeule['synthese']['employes']);
    }

    public function test_la_page_filtre_par_antenne_et_la_montre_dans_la_grille(): void
    {
        $dikhil = Antenne::factory()->create(['nom' => 'Antenne de Dikhil']);
        $this->employe->update(['antenne_id' => $dikhil->id]);
        Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Siege', 'departement_id' => $this->departement->id]);

        $composant = Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->assertSee('Moussa Demandeur')->assertSee('Awa Siege')
            ->assertSee('Antenne de Dikhil');

        $composant->set('antenne_id', $dikhil->id)
            ->assertSee('Moussa Demandeur')->assertDontSee('Awa Siege')
            ->assertSee(route('presence.rapport.pdf', ['du' => now()->startOfMonth()->toDateString(), 'au' => now()->toDateString(), 'departement' => $this->departement->id, 'antenne' => $dikhil->id]));

        // Une antenne qui n'existe pas est ignorée plutôt que de vider le rapport.
        $composant->set('antenne_id', 9999)->assertSet('antenne_id', null)->assertSee('Awa Siege');
    }

    public function test_le_filtre_des_antennes_n_apparait_qu_une_fois_une_antenne_creee(): void
    {
        $page = Livewire::actingAs($this->compteManager)->test(Rapport::class);
        $page->assertDontSee('Toutes les antennes');

        Antenne::factory()->create();

        Livewire::actingAs($this->compteManager)->test(Rapport::class)->assertSee('Toutes les antennes');
    }

    public function test_une_periode_invalide_affiche_un_message(): void
    {
        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->set('date_debut', '2026-09-10')
            ->set('date_fin', '2026-09-01')
            ->assertSee('La date de fin doit être postérieure')
            ->set('date_fin', '2026-12-31')
            ->assertSee('ne peut pas dépasser 92 jours');
    }

    public function test_l_acces_est_refuse_aux_comptes_sans_equipe_ni_role(): void
    {
        $this->actingAs(User::factory()->create())->get('/presence/rapport')->assertForbidden();
    }

    private function compteDg(): User
    {
        $dg = $this->creerCompteDg();

        return $dg;
    }
}
