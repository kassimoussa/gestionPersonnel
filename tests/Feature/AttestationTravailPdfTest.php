<?php

namespace Tests\Feature;

use App\Models\AttestationTravail;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\ParametresApplication;
use App\Models\User;
use App\Services\Documents\ArabePourPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Attestation de travail délivrée par le service du personnel : même en-tête bilingue que
 * l'attestation de congé, une phrase qui certifie l'emploi de l'agent, signature du directeur général.
 */
class AttestationTravailPdfTest extends TestCase
{
    use RefreshDatabase;

    private Employe $employe;

    private AttestationTravail $attestation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-20 09:00:00');

        ParametresApplication::courants()->update([
            'nom_application' => 'ANEFIP',
            'entete_documents' => "République de Djibouti\nUnité - Égalité - Paix\nMinistère du Travail\nAgence Nationale de l'Emploi",
            'entete_documents_ar' => "جمهورية جيبوتي\nوحدة - مساواة - سلام\nوزارة العمل\nالوكالة الوطنية للتوظيف",
        ]);
        $this->creerCompteDg(['prenom' => 'Abdoulkader', 'nom' => 'Abdillahi Isse']);

        $this->employe = Employe::factory()->create([
            'prenom' => 'Ladane', 'nom' => 'Assoweh Elmi', 'sexe' => 'F',
            'poste' => "Coordinatrice de l'antenne régionale d'ALI-SABIEH",
            'date_embauche' => '2019-03-04', 'actif' => true,
            'departement_id' => Departement::factory()->create(['nom' => 'Direction Emploi'])->id,
        ]);
        $this->attestation = AttestationTravail::factory()->for($this->employe)->create([
            'annee' => 2026, 'numero' => 12, 'date_attestation' => '2026-10-20 09:00:00',
        ]);
    }

    public function test_le_rh_telecharge_l_attestation_delivree(): void
    {
        $this->actingAs($this->creerCompteRh())
            ->get(route('employes.attestation-travail', $this->attestation))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_le_texte_certifie_l_emploi_de_l_agent(): void
    {
        $html = $this->htmlDeLAttestation();

        foreach ([
            'ATTESTATION DE TRAVAIL',
            'Je soussigné',
            'ABDOULKADER ABDILLAHI ISSE',
            e("Directeur Général de l'ANEFIP"),
            'certifie que',
            'Madame',
            'LADANE ASSOWEH ELMI',
            e("employée à l'ANEFIP"),
            'en qualité de',
            e("Coordinatrice de l'antenne régionale d'ALI-SABIEH"),
            'depuis le',
            '04 Mars 2019',
            'Cette attestation est établie pour servir et valoir ce que de droit.',
        ] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }

        $this->assertStringNotContainsString('atteste que', $html);
        // L'unité de l'agent n'est pas rappelée entre parenthèses après son poste.
        $this->assertStringNotContainsString('Direction Emploi', $html);
        $this->assertStringNotContainsString('(Direction', $html);
    }

    public function test_la_reference_et_la_date_sont_celles_de_la_delivrance(): void
    {
        $arabe = new ArabePourPdf;

        // Téléchargée plus tard, l'attestation garde son numéro et sa date.
        $this->travelTo('2026-11-02 09:00:00');
        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('Réf : N° 12/RH', $html);
        $this->assertStringContainsString($arabe->visuel('رقم : 12/RH'), $html);
        $this->assertStringContainsString('Date : 20 Octobre 2026', $html);
        $this->assertStringContainsString($arabe->visuel('تاريخ : 20 أكتوبر 2026'), $html);
    }

    public function test_l_en_tete_est_celui_de_l_attestation_de_conge(): void
    {
        $html = $this->htmlDeLAttestation();
        $arabe = new ArabePourPdf;

        foreach (['جمهورية جيبوتي', 'وحدة - مساواة - سلام', 'وزارة العمل', 'الوكالة الوطنية للتوظيف'] as $ligne) {
            $this->assertStringContainsString($arabe->visuel($ligne), $html);
        }

        $this->assertStringContainsString('Le Directeur Général', $html);
        $this->assertStringContainsString($arabe->visuel('المدير العام'), $html);
        $this->assertStringContainsString('ABDOULKADER ABDILLAHI ISSE', $html);
    }

    public function test_les_mentions_inconnues_sont_omises_de_la_phrase(): void
    {
        $this->employe->update(['sexe' => null, 'poste' => null, 'departement_id' => null, 'date_embauche' => null]);

        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString(e("employé(e) à l'ANEFIP"), $html);
        $this->assertStringNotContainsString('en qualité de', $html);
        $this->assertStringNotContainsString('depuis le', $html);
        $this->assertStringNotContainsString('Madame', $html);
        $this->assertStringNotContainsString('Monsieur', $html);
        $this->assertStringNotContainsString('()', $html);
    }

    public function test_la_preposition_s_elide_devant_un_poste_qui_commence_par_une_voyelle(): void
    {
        $this->employe->update(['poste' => 'Ingénieur Logiciel']);
        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString(e("en qualité d'").'<span class="nom">Ingénieur Logiciel</span>', $html);

        $this->employe->update(['poste' => 'Comptable']);
        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('en qualité de <span class="nom">Comptable</span>', $html);
    }

    public function test_la_signature_porte_le_titre_du_directeur_general_et_le_pied_de_page(): void
    {
        ParametresApplication::courants()->update(['pied_page_documents' => 'Rue Louis Dosé. Site Web : www.anefip.dj']);

        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString(e("DIRECTEUR GÉNÉRAL DE L'ANEFIP"), $html);
        $this->assertStringContainsString('<div class="pied">Rue Louis Dosé. Site Web : www.anefip.dj</div>', $html);
    }

    public function test_un_employe_de_sexe_masculin_est_nomme_monsieur(): void
    {
        $this->employe->update(['sexe' => 'M']);

        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('Monsieur', $html);
        $this->assertStringContainsString(e("employé à l'ANEFIP"), $html);
    }

    public function test_seuls_les_comptes_qui_gerent_le_personnel_la_telechargent(): void
    {
        $url = route('employes.attestation-travail', $this->attestation);

        $this->get($url)->assertRedirect(route('login'));

        $sansDroit = User::factory()->create(['employe_id' => Employe::factory()->create()->id]);
        $this->actingAs($sansDroit)->get($url)->assertForbidden();

        // Le responsable de l'unité voit son équipe mais n'a pas ses attestations.
        $chef = Employe::factory()->create();
        $this->employe->departement->update(['responsable_id' => $chef->id]);
        $this->actingAs(User::factory()->create(['employe_id' => $chef->id]))->get($url)->assertForbidden();

        $this->actingAs($this->creerCompteDg(['prenom' => 'Autre', 'nom' => 'Directeur']))->get($url)->assertOk();
    }

    public function test_une_attestation_delivree_reste_telechargeable_apres_le_depart_de_l_employe(): void
    {
        $this->employe->update(['actif' => false]);

        $this->actingAs($this->creerCompteRh())
            ->get(route('employes.attestation-travail', $this->attestation))
            ->assertOk();
    }

    private function htmlDeLAttestation(): string
    {
        return $this->htmlDuPdf('employes.attestation-travail', route('employes.attestation-travail', $this->attestation), $this->creerCompteRh());
    }
}
