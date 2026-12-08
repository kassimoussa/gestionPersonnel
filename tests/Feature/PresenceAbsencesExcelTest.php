<?php

namespace Tests\Feature;

use App\Livewire\Presence\Rapport;
use App\Models\Antenne;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\JustificatifAbsence;
use App\Models\Pointage;
use App\Models\User;
use App\Services\LecteurClasseurXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * Export Excel des absences d'une période : une ligne par jour d'absence, avec les filtres et le périmètre
 * du rapport de présence. Un jour sans pointage importé n'est jamais une absence.
 */
class PresenceAbsencesExcelTest extends TestCase
{
    use RefreshDatabase;

    private User $compteManager;

    private Employe $employe;

    protected function setUp(): void
    {
        parent::setUp();

        // Mercredi 16 septembre 2026 ; weekend configuré : vendredi-samedi.
        $this->travelTo('2026-09-16 12:00:00');

        $manager = Employe::factory()->create();
        $departement = Departement::factory()->create(['nom' => 'Comptabilité', 'responsable_id' => $manager->id]);
        $this->employe = Employe::factory()->create([
            'prenom' => 'Moussa', 'nom' => 'Demandeur', 'matricule' => 'ANF-0007', 'departement_id' => $departement->id, 'date_embauche' => '2026-01-05',
        ]);
        Employe::factory()->create([
            'prenom' => 'Hodan', 'nom' => 'Ailleurs', 'departement_id' => Departement::factory()->create(['nom' => 'Logistique'])->id, 'date_embauche' => '2026-01-05',
        ]);
        $this->compteManager = User::factory()->create(['employe_id' => $manager->id]);

        // Les pointages des 14 et 15 ont été importés (par un collègue), pas ceux de Moussa : il est absent ces jours-là.
        $this->enregistrerLesPointagesDuJour('2026-09-14', '2026-09-15');
        Pointage::factory()->for($this->employe)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);
    }

    public function test_le_manager_telecharge_le_classeur_des_absences_de_son_perimetre(): void
    {
        $reponse = $this->actingAs($this->compteManager)
            ->get(route('presence.rapport.absences', ['du' => '2026-09-13', 'au' => '2026-09-16']))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertStringContainsString('absences-2026-09-13-2026-09-16.xlsx', $reponse->headers->get('content-disposition'));
    }

    public function test_un_mois_complet_donne_un_fichier_nomme_par_mois(): void
    {
        $reponse = $this->actingAs($this->compteManager)
            ->get(route('presence.rapport.absences', ['du' => '2026-09-01', 'au' => '2026-09-30']))
            ->assertOk();

        $this->assertStringContainsString('absences-2026-09.xlsx', $reponse->headers->get('content-disposition'));
    }

    public function test_la_feuille_donne_une_ligne_par_employe_avec_ses_totaux_et_ses_dates(): void
    {
        $lignes = $this->lignesDuClasseur(['du' => '2026-09-13', 'au' => '2026-09-16']);

        $this->assertSame(
            ['Matricule', 'Employé', 'Département', 'Antenne', 'Absences non justifiées', 'Absences justifiées', 'Total', 'Dates non justifiées', 'Dates justifiées'],
            $lignes[0],
        );
        // Moussa : absent le lundi 14 et le mardi 15, sur une seule ligne.
        $this->assertSame(
            [['ANF-0007', 'Moussa Demandeur', 'Comptabilité', 'Sans antenne', '2', '0', '2', '14/09, 15/09', '']],
            array_slice($lignes, 1),
        );
    }

    public function test_une_absence_justifiee_est_comptee_a_part_avec_sa_date(): void
    {
        JustificatifAbsence::factory()->accepte()->create(['employe_id' => $this->employe->id, 'date' => '2026-09-15', 'motif' => 'Décès dans la famille']);
        // Un justificatif en attente ne change rien : l'absence reste non justifiée.
        JustificatifAbsence::factory()->create(['employe_id' => $this->employe->id, 'date' => '2026-09-14', 'motif' => 'Rendez-vous médical']);

        $ligne = $this->lignesDuClasseur(['du' => '2026-09-13', 'au' => '2026-09-16'])[1];

        $this->assertSame(['1', '1', '2', '14/09', '15/09'], array_slice($ligne, 4));
    }

    public function test_une_periode_a_cheval_sur_deux_annees_donne_l_annee_dans_les_dates(): void
    {
        $this->employe->update(['date_embauche' => '2025-01-05']);
        // Le 1er janvier n'a pas de pointage importé : ni présence ni absence.
        $this->enregistrerLesPointagesDuJour('2025-12-30', '2025-12-31', '2026-01-04');
        Pointage::factory()->for($this->employe)->create(['date' => '2025-12-30', 'heure_arrivee' => '08:00:00']);

        $ligne = $this->lignesDuClasseur(['du' => '2025-12-29', 'au' => '2026-01-04'])[1];

        $this->assertSame('31/12/2025, 04/01/2026', $ligne[7]);
    }

    public function test_un_jour_sans_pointage_importe_n_est_pas_une_absence(): void
    {
        // Période du 17 au 19 : jour à venir, puis weekend. Et le 16 est en cours : aucune absence à lister.
        $this->assertSame([], array_slice($this->lignesDuClasseur(['du' => '2026-09-16', 'au' => '2026-09-19']), 1));

        // Sans aucun pointage importé le 12, Moussa n'y est pas non plus déclaré absent.
        $this->assertSame([], array_slice($this->lignesDuClasseur(['du' => '2026-09-10', 'au' => '2026-09-12']), 1));
    }

    public function test_le_classeur_ne_garde_que_les_employes_avec_des_absences_et_les_classe_par_nom(): void
    {
        $awa = Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Assidue', 'departement_id' => $this->employe->departement_id, 'date_embauche' => '2026-01-05']);
        Pointage::factory()->for($awa)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);
        Pointage::factory()->for($awa)->create(['date' => '2026-09-14', 'heure_arrivee' => '08:00:00']);
        $zahra = Employe::factory()->create(['prenom' => 'Zahra', 'nom' => 'Zebre', 'departement_id' => $this->employe->departement_id, 'date_embauche' => '2026-01-05']);
        Pointage::factory()->for($zahra)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);
        Pointage::factory()->for($zahra)->create(['date' => '2026-09-14', 'heure_arrivee' => '08:00:00']);

        $lignes = array_slice($this->lignesDuClasseur(['du' => '2026-09-13', 'au' => '2026-09-16']), 1);

        // Awa (assidue le 13 et le 14) est absente le 15 seulement ; Zahra de même ; Moussa les 14 et 15 : trois lignes.
        $this->assertSame(
            [['Awa Assidue', '1', '15/09'], ['Moussa Demandeur', '2', '14/09, 15/09'], ['Zahra Zebre', '1', '15/09']],
            array_map(fn (array $ligne) => [$ligne[1], $ligne[6], $ligne[7]], $lignes),
        );
    }

    public function test_le_classeur_applique_la_recherche_le_departement_et_l_antenne_de_la_page(): void
    {
        $dikhil = Antenne::factory()->create(['nom' => 'Antenne de Dikhil']);
        $this->employe->update(['antenne_id' => $dikhil->id]);
        $awa = Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Siege', 'departement_id' => $this->employe->departement_id, 'date_embauche' => '2026-01-05']);
        Pointage::factory()->for($awa)->create(['date' => '2026-09-13', 'heure_arrivee' => '08:00:00']);
        $periode = ['du' => '2026-09-13', 'au' => '2026-09-16'];

        $noms = fn (array $parametres) => array_column(array_slice($this->lignesDuClasseur($parametres), 1), 1);

        $this->assertSame(['Awa Siege', 'Moussa Demandeur'], $noms($periode));
        $this->assertSame(['Moussa Demandeur'], $noms([...$periode, 'antenne' => (string) $dikhil->id]));
        $this->assertSame(['Awa Siege'], $noms([...$periode, 'q' => 'awa']));
        // Le manager ne sort jamais de son périmètre, même en forçant un autre département.
        $this->assertSame(['Awa Siege', 'Moussa Demandeur'], $noms([...$periode, 'departement' => (string) Departement::where('nom', 'Logistique')->value('id')]));
        $this->assertSame('Antenne de Dikhil', $this->lignesDuClasseur([...$periode, 'antenne' => (string) $dikhil->id])[1][3]);
    }

    public function test_la_synthese_d_un_mois_complet_porte_le_nom_du_mois(): void
    {
        $texte = $this->textesDuClasseur(['du' => '2026-09-01', 'au' => '2026-09-30']);

        $this->assertStringContainsString('Absences — septembre 2026', $texte);
    }

    public function test_la_feuille_de_synthese_rappelle_la_periode_les_totaux_et_les_jours_sans_pointage(): void
    {
        JustificatifAbsence::factory()->accepte()->create(['employe_id' => $this->employe->id, 'date' => '2026-09-15']);

        $texte = $this->textesDuClasseur(['du' => '2026-09-10', 'au' => '2026-09-16']);

        foreach (['Absences de la période', 'du 10/09/2026 au 16/09/2026', 'Tous mes départements', 'Absences non justifiées', 'Absences justifiées', 'Employés concernés', 'Jours sans pointage importé', '10/09/2026'] as $attendu) {
            $this->assertStringContainsString($attendu, $texte);
        }
    }

    public function test_le_bouton_ouvre_une_fenetre_d_export_dont_le_mois_par_defaut_est_le_mois_precedent(): void
    {
        $page = Livewire::actingAs($this->compteManager)->test(Rapport::class);

        // Le bouton est toujours là, même quand la période de la page est invalide : l'export a ses propres filtres.
        $page->assertSee('Exporter les absences')->assertSet('exportOuvert', false)
            ->set('date_fin', '2026-08-01')->assertSee('Exporter les absences');

        $page->call('ouvrirExport')
            ->assertSet('exportOuvert', true)
            ->assertSet('exportMois', '2026-08')
            ->assertSee('Une ligne par employé absent')
            ->assertSee(route('presence.rapport.absences', ['du' => '2026-08-01', 'au' => '2026-08-31']));

        $page->call('fermerExport')->assertSet('exportOuvert', false);
    }

    public function test_la_fenetre_d_export_ne_reprend_pas_les_filtres_de_la_page(): void
    {
        $dikhil = Antenne::factory()->create();

        Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->set('date_debut', '2026-09-01')
            ->set('date_fin', '2026-09-16')
            ->set('antenne_id', $dikhil->id)
            ->set('recherche', 'Moussa')
            ->set('filtre', 'anomalies')
            ->call('ouvrirExport')
            ->assertSee(route('presence.rapport.absences', ['du' => '2026-08-01', 'au' => '2026-08-31']));
    }

    public function test_la_fenetre_d_export_a_ses_propres_filtres_mois_departement_et_antenne(): void
    {
        $dikhil = Antenne::factory()->create();

        $page = Livewire::actingAs($this->compteManager)
            ->test(Rapport::class)
            ->call('ouvrirExport')
            ->set('exportMois', '2026-02')
            ->set('exportDepartementId', $this->employe->departement_id)
            ->set('exportAntenneId', $dikhil->id);

        // Février 2026 a 28 jours.
        $page->assertSee(route('presence.rapport.absences', ['du' => '2026-02-01', 'au' => '2026-02-28', 'departement' => $this->employe->departement_id, 'antenne' => $dikhil->id]));
        // Les filtres de la page, eux, n'ont pas bougé.
        $page->assertSet('antenne_id', null);
    }

    public function test_la_fenetre_d_export_propose_les_derniers_mois_et_ignore_un_mois_ou_un_filtre_inconnu(): void
    {
        $page = Livewire::actingAs($this->compteManager)->test(Rapport::class)->call('ouvrirExport');

        $mois = $page->viewData('moisPossibles');
        $this->assertCount(24, $mois);
        $this->assertSame(['2026-09', 'Septembre 2026'], [$mois[0]['valeur'], $mois[0]['libelle']]);
        $this->assertSame('2024-10', $mois[23]['valeur']);

        // Un mois hors liste, un département hors de son périmètre ou une antenne inexistante sont écartés.
        $page->set('exportMois', '2030-01')
            ->set('exportDepartementId', Departement::where('nom', 'Logistique')->value('id'))
            ->set('exportAntenneId', 9999)
            ->assertSet('exportMois', '2026-08')
            ->assertSet('exportDepartementId', null)
            ->assertSet('exportAntenneId', null);
    }

    public function test_l_export_est_reserve_a_ceux_qui_consultent_la_presence_et_exige_une_periode_valide(): void
    {
        $url = route('presence.rapport.absences', ['du' => '2026-09-13', 'au' => '2026-09-16']);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        $this->actingAs($this->compteManager)->from('/presence/rapport')
            ->get(route('presence.rapport.absences', ['du' => '2026-09-16', 'au' => '2026-09-13']))
            ->assertSessionHasErrors('au');

        $this->actingAs($this->compteManager)->from('/presence/rapport')
            ->get(route('presence.rapport.absences', ['du' => '2026-01-01', 'au' => '2026-09-16']))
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
        $chemin = $this->enregistrerLeClasseur($parametres);

        try {
            return (new LecteurClasseurXlsx)->lignes($chemin);
        } finally {
            unlink($chemin);
        }
    }

    /**
     * Tous les textes du classeur téléchargé (feuilles comprises), à la suite.
     *
     * @param  array<string, string>  $parametres
     */
    private function textesDuClasseur(array $parametres): string
    {
        $chemin = $this->enregistrerLeClasseur($parametres);
        $archive = new ZipArchive;
        $archive->open($chemin);
        $textes = html_entity_decode(strip_tags(str_replace('</si>', "\n", (string) $archive->getFromName('xl/sharedStrings.xml'))));
        $archive->close();
        unlink($chemin);

        return $textes;
    }

    /**
     * @param  array<string, string>  $parametres
     */
    private function enregistrerLeClasseur(array $parametres): string
    {
        $reponse = $this->actingAs($this->compteManager)->get(route('presence.rapport.absences', $parametres))->assertOk();

        $chemin = tempnam(sys_get_temp_dir(), 'absences');
        file_put_contents($chemin, $reponse->getContent());

        return $chemin;
    }
}
